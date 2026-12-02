<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $rider_id
 * @property int|null $zone_id
 * @property DeliveryStatus $status
 * @property string $tracking_code
 * @property int $fee_minor
 * @property int $cost_minor
 * @property string $currency
 * @property string|null $handoff_code_hash
 * @property Carbon|null $pickup_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $failed_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'order_id',
    'rider_id',
    'zone_id',
    'status',
    'tracking_code',
    'fee_minor',
    'cost_minor',
    'currency',
    'handoff_code_hash',
    'pickup_at',
    'delivered_at',
    'failed_at',
    'notes',
])]
class Delivery extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'fee_minor' => 'integer',
            'cost_minor' => 'integer',
            'pickup_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<DeliveryRider, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(DeliveryRider::class, 'rider_id');
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    /** @return HasMany<DeliveryAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(DeliveryAssignment::class);
    }

    /** @return HasMany<DeliveryEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(DeliveryEvent::class)->orderBy('created_at');
    }

    /** @return HasMany<DeliveryProof, $this> */
    public function proofs(): HasMany
    {
        return $this->hasMany(DeliveryProof::class);
    }

    /** @return HasMany<DeliveryIssue, $this> */
    public function issues(): HasMany
    {
        return $this->hasMany(DeliveryIssue::class);
    }

    /** @return HasMany<RiderLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(RiderLocation::class);
    }
}
