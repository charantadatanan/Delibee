<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Exceptions\DeliveryException;
use App\Models\Delivery;
use App\Models\DeliveryRider;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Owns the delivery lifecycle: creation at checkout, rider assignment and
 * the status state machine. Orders are split per seller, so every order has
 * exactly one delivery.
 */
class DeliveryService
{
    /**
     * Create the pending delivery for an order. Idempotent: checkout runs in
     * a transaction and callers may retry, so the order_id unique key and
     * firstOrCreate keep exactly one delivery per order.
     */
    public function createForOrder(Order $order): Delivery
    {
        return DB::transaction(function () use ($order): Delivery {
            $delivery = Delivery::query()->firstOrCreate(
                ['order_id' => $order->id],
                [
                    'status' => DeliveryStatus::Pending,
                    'tracking_code' => $this->trackingCode(),
                    'fee_minor' => $order->shipping_minor,
                    'cost_minor' => 0,
                    'currency' => $order->currency,
                ],
            );

            if ($delivery->wasRecentlyCreated) {
                $delivery->events()->create([
                    'status' => DeliveryStatus::Pending,
                    'note' => 'Delivery created.',
                ]);
            }

            return $delivery;
        });
    }

    /**
     * Put a rider on a delivery. Reassignment is allowed while the delivery
     * has not been accepted, and every assignment is kept as history.
     */
    public function assign(Delivery $delivery, DeliveryRider $rider, User $actor): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider, $actor): Delivery {
            if (! in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Assigned], true)) {
                throw new DeliveryException(
                    "Delivery {$delivery->tracking_code} cannot be assigned while {$delivery->status->value}."
                );
            }

            $occurredAt = now();

            $delivery->update([
                'rider_id' => $rider->id,
                'status' => DeliveryStatus::Assigned,
            ]);

            $delivery->assignments()->create([
                'rider_id' => $rider->id,
                'assigned_by' => $actor->id,
                'assigned_at' => $occurredAt,
            ]);

            $delivery->events()->create([
                'status' => DeliveryStatus::Assigned,
                'note' => "Assigned to rider {$rider->id}.",
                'created_by' => $actor->id,
            ]);

            return $delivery->refresh();
        });
    }

    /**
     * A rider takes an unassigned delivery from the pool. Locking the row
     * prevents two riders claiming the same delivery at once, and one rider
     * may hold any number of deliveries.
     */
    public function claim(Delivery $delivery, DeliveryRider $rider, User $actor): Delivery
    {
        if ($rider->user_id !== $actor->id) {
            throw new DeliveryException('Only the rider can claim a delivery for themselves.');
        }

        return DB::transaction(function () use ($delivery, $rider, $actor): Delivery {
            $fresh = Delivery::query()
                ->whereKey($delivery->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($fresh->rider_id !== null || $fresh->status !== DeliveryStatus::Pending) {
                throw new DeliveryException(
                    "Delivery {$fresh->tracking_code} has already been taken."
                );
            }

            $occurredAt = now();

            $fresh->update([
                'rider_id' => $rider->id,
                'status' => DeliveryStatus::Assigned,
            ]);

            $fresh->assignments()->create([
                'rider_id' => $rider->id,
                'assigned_by' => $actor->id,
                'assigned_at' => $occurredAt,
            ]);

            $fresh->events()->create([
                'status' => DeliveryStatus::Assigned,
                'note' => "Claimed by {$actor->name}.",
                'created_by' => $actor->id,
            ]);

            return $fresh->refresh();
        });
    }

    /**
     * Move the delivery one step along the state machine and mirror the
     * outcome on the order when it is delivered.
     */
    public function advance(Delivery $delivery, DeliveryStatus $status, User $actor, ?string $note = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $status, $actor, $note): Delivery {
            if (! $delivery->status->canTransitionTo($status)) {
                throw new DeliveryException(
                    "Delivery {$delivery->tracking_code} cannot move from {$delivery->status->value} to {$status->value}."
                );
            }

            $occurredAt = now();

            $attributes = ['status' => $status];

            if ($status === DeliveryStatus::PickedUp) {
                $attributes['pickup_at'] = $occurredAt;
            }

            if ($status === DeliveryStatus::Delivered) {
                $attributes['delivered_at'] = $occurredAt;
            }

            if ($status === DeliveryStatus::Failed) {
                $attributes['failed_at'] = $occurredAt;
            }

            $delivery->update($attributes);

            $delivery->events()->create([
                'status' => $status,
                'note' => $note,
                'created_by' => $actor->id,
            ]);

            $this->syncAssignment($delivery, $status, $occurredAt);

            if ($status === DeliveryStatus::Delivered) {
                $this->markOrderDelivered($delivery, $actor, $occurredAt);
            }

            return $delivery->refresh();
        });
    }

    /**
     * The happy-path next step, or null when the delivery is terminal.
     */
    public function nextStatus(Delivery $delivery): ?DeliveryStatus
    {
        return match ($delivery->status) {
            DeliveryStatus::Assigned => DeliveryStatus::Accepted,
            DeliveryStatus::Accepted => DeliveryStatus::PickedUp,
            DeliveryStatus::PickedUp => DeliveryStatus::InTransit,
            DeliveryStatus::InTransit => DeliveryStatus::Delivered,
            default => null,
        };
    }

    public function cancel(Delivery $delivery, User $actor, ?string $note = null): Delivery
    {
        return $this->advance($delivery, DeliveryStatus::Cancelled, $actor, $note);
    }

    private function syncAssignment(Delivery $delivery, DeliveryStatus $status, CarbonInterface $occurredAt): void
    {
        if (! in_array($status, [DeliveryStatus::Accepted, DeliveryStatus::Delivered], true)) {
            return;
        }

        $assignment = $delivery->assignments()->latest('id')->first();

        if ($assignment === null) {
            return;
        }

        if ($status === DeliveryStatus::Accepted && $assignment->accepted_at === null) {
            $assignment->update(['accepted_at' => $occurredAt]);
        }

        if ($status === DeliveryStatus::Delivered) {
            $assignment->update(['completed_at' => $occurredAt]);
        }
    }

    /**
     * A delivered delivery completes its order. The order event is written
     * once even if the delivery is advanced again.
     */
    private function markOrderDelivered(Delivery $delivery, User $actor, CarbonInterface $occurredAt): void
    {
        $order = $delivery->order;

        if ($order === null) {
            return;
        }

        if ($order->status !== OrderStatus::Delivered) {
            $order->update([
                'status' => OrderStatus::Delivered,
                'delivered_at' => $occurredAt,
            ]);
        }

        $alreadyRecorded = $order->statusEvents()
            ->where('status', OrderStatus::Delivered)
            ->exists();

        if (! $alreadyRecorded) {
            $order->statusEvents()->create([
                'status' => OrderStatus::Delivered,
                'note' => 'Delivery completed.',
                'created_by' => $actor->id,
            ]);
        }
    }

    private function trackingCode(): string
    {
        do {
            $code = 'TRK-'.Str::upper(Str::random(10));
        } while (Delivery::query()->where('tracking_code', $code)->exists());

        return $code;
    }
}
