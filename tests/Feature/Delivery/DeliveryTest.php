<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Exceptions\DeliveryException;
use App\Models\Business;
use App\Models\CartItem;
use App\Models\Delivery;
use App\Models\DeliveryRider;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\DeliveryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;

function deliveryCheckoutAddress(): array
{
    return [
        'name' => 'Cora Customer',
        'line1' => '12 Market Street',
        'city' => 'Quezon City',
        'postal_code' => '1100',
        'phone' => '+63 900 000 0000',
    ];
}

it('creates one pending delivery per order at checkout', function () {
    $customer = User::factory()->create();

    $businessA = Business::factory()->create();
    $businessB = Business::factory()->create();

    $productA = Product::factory()->for($businessA)->create(['stock' => 10, 'price_minor' => 5000]);
    $productB = Product::factory()->for($businessB)->create(['stock' => 10, 'price_minor' => 7000]);

    CartItem::create(['user_id' => $customer->id, 'product_id' => $productA->id, 'quantity' => 1]);
    CartItem::create(['user_id' => $customer->id, 'product_id' => $productB->id, 'quantity' => 1]);

    $orders = app(CheckoutService::class)->place($customer, deliveryCheckoutAddress());

    expect($orders)->toHaveCount(2)
        ->and(Delivery::count())->toBe(2);

    foreach ($orders as $order) {
        $delivery = $order->delivery()->first();

        expect($delivery)->not->toBeNull()
            ->and($delivery->status)->toBe(DeliveryStatus::Pending)
            ->and($delivery->tracking_code)->toStartWith('TRK-')
            ->and($delivery->fee_minor)->toBe($order->shipping_minor)
            ->and($delivery->cost_minor)->toBe(0)
            ->and($delivery->currency)->toBe($order->currency);

        expect($delivery->events()->where('status', DeliveryStatus::Pending)->count())->toBe(1);
    }

    expect(Delivery::query()->distinct()->count('tracking_code'))->toBe(2);
});

it('creates a delivery for an order only once', function () {
    $order = Order::factory()->create(['shipping_minor' => 1500, 'currency' => 'PHP']);
    $service = app(DeliveryService::class);

    $first = $service->createForOrder($order);
    $second = $service->createForOrder($order->fresh());

    expect($second->id)->toBe($first->id)
        ->and(Delivery::query()->where('order_id', $order->id)->count())->toBe(1)
        ->and($first->events()->count())->toBe(1);
});

it('assigns a rider and advances the delivery through to delivered', function () {
    $order = Order::factory()->create(['status' => OrderStatus::Pending]);
    $riderUser = User::factory()->create();
    $rider = DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'motorcycle',
        'plate_number' => 'ABC 1234',
        'status' => 'active',
    ]);

    $service = app(DeliveryService::class);
    $delivery = $service->createForOrder($order);

    $delivery = $service->assign($delivery, $rider, $riderUser);

    expect($delivery->status)->toBe(DeliveryStatus::Assigned)
        ->and($delivery->rider_id)->toBe($rider->id)
        ->and($service->nextStatus($delivery))->toBe(DeliveryStatus::Accepted);

    foreach ([
        DeliveryStatus::Accepted,
        DeliveryStatus::PickedUp,
        DeliveryStatus::InTransit,
        DeliveryStatus::Delivered,
    ] as $status) {
        $delivery = $service->advance($delivery, $status, $riderUser, "Moved to {$status->value}.");
    }

    $delivery->refresh();
    $order->refresh();

    $assignment = $delivery->assignments()->latest('id')->first();

    expect($delivery->status)->toBe(DeliveryStatus::Delivered)
        ->and($delivery->pickup_at)->not->toBeNull()
        ->and($delivery->delivered_at)->not->toBeNull()
        ->and($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->delivered_at)->not->toBeNull()
        ->and($delivery->events()->where('status', DeliveryStatus::Delivered)->count())->toBe(1)
        ->and($order->statusEvents()->where('status', OrderStatus::Delivered)->count())->toBe(1);

    expect($assignment)->not->toBeNull()
        ->and($assignment->accepted_at)->not->toBeNull()
        ->and($assignment->completed_at)->not->toBeNull();

    expect($service->nextStatus($delivery))->toBeNull();
});

it('rejects an invalid delivery transition', function () {
    $order = Order::factory()->create();
    $actor = User::factory()->create();
    $service = app(DeliveryService::class);

    $delivery = $service->createForOrder($order);

    expect(fn () => $service->advance($delivery, DeliveryStatus::Delivered, $actor))
        ->toThrow(DeliveryException::class);
});

it('allows riders through the rider middleware and forbids customers', function () {
    $this->seed(RoleSeeder::class);

    Route::middleware(['web', 'rider'])->get('/_delivery/rider-ping', fn () => response('rider ok'));

    $rider = User::factory()->create();
    $rider->assignRole('rider');

    $customer = User::factory()->create();
    $customer->assignRole('customer');

    $this->actingAs($rider)->get('/_delivery/rider-ping')->assertOk();
    $this->actingAs($customer)->get('/_delivery/rider-ping')->assertForbidden();
});

it('lets a rider claim multiple unassigned deliveries', function () {
    $riderUser = User::factory()->create();
    $rider = DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'motorcycle',
        'plate_number' => 'ABC 1234',
        'status' => 'active',
    ]);

    $service = app(DeliveryService::class);
    $first = $service->createForOrder(Order::factory()->create());
    $second = $service->createForOrder(Order::factory()->create());

    $first = $service->claim($first, $rider, $riderUser);
    $second = $service->claim($second, $rider, $riderUser);

    expect($first->status)->toBe(DeliveryStatus::Assigned)
        ->and($second->status)->toBe(DeliveryStatus::Assigned)
        ->and($first->rider_id)->toBe($rider->id)
        ->and($second->rider_id)->toBe($rider->id)
        ->and($rider->deliveries()->count())->toBe(2)
        ->and($first->assignments()->count())->toBe(1)
        ->and($first->events()->where('status', DeliveryStatus::Assigned)->count())->toBe(1);
});

it('rejects a claim when another rider already took the delivery', function () {
    $firstUser = User::factory()->create();
    $firstRider = DeliveryRider::create(['user_id' => $firstUser->id, 'status' => 'active']);

    $secondUser = User::factory()->create();
    $secondRider = DeliveryRider::create(['user_id' => $secondUser->id, 'status' => 'active']);

    $service = app(DeliveryService::class);
    $delivery = $service->createForOrder(Order::factory()->create());

    $service->claim($delivery, $firstRider, $firstUser);

    expect(fn () => $service->claim($delivery->fresh(), $secondRider, $secondUser))
        ->toThrow(DeliveryException::class)
        ->and($delivery->fresh()->rider_id)->toBe($firstRider->id);
});

it('enforces one delivery per order in the database', function () {
    $order = Order::factory()->create();
    $service = app(DeliveryService::class);

    $service->createForOrder($order);

    expect(fn () => Delivery::create([
        'order_id' => $order->id,
        'status' => DeliveryStatus::Pending,
        'tracking_code' => 'TRK-DUPLICATE',
        'fee_minor' => 0,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]))->toThrow(QueryException::class);
});
