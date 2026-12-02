<?php

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryRider;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
});

it('shows the delivery dispatch board to admins', function () {
    $order = Order::factory()->create(['number' => 'DB-DISPATCH-01']);

    Delivery::create([
        'order_id' => $order->id,
        'status' => DeliveryStatus::Pending,
        'tracking_code' => 'TRK-DISPATCH01',
        'fee_minor' => $order->shipping_minor,
        'cost_minor' => 0,
        'currency' => $order->currency,
    ]);

    $riderUser = User::factory()->create(['name' => 'Dispatch Rider']);
    $riderUser->assignRole('rider');

    DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'motorcycle',
        'status' => 'active',
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.deliveries'))
        ->assertOk()
        ->assertSee('DB-DISPATCH-01')
        ->assertSee('TRK-DISPATCH01')
        ->assertSee('Dispatch Rider');
});

it('lets an admin assign an active rider to a delivery', function () {
    $order = Order::factory()->create();

    $delivery = Delivery::create([
        'order_id' => $order->id,
        'status' => DeliveryStatus::Pending,
        'tracking_code' => 'TRK-ASSIGN01',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    $riderUser = User::factory()->create(['name' => 'Assignable Rider']);
    $riderUser->assignRole('rider');

    $rider = DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'scooter',
        'status' => 'active',
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.deliveries')
        ->set("riderSelections.{$delivery->id}", (string) $rider->id)
        ->call('assign', $delivery->id)
        ->assertHasNoErrors();

    expect($delivery->fresh()->rider_id)->toBe($rider->id)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Assigned);
});

it('forbids non-admins from the delivery dispatch board', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)
        ->get(route('admin.deliveries'))
        ->assertForbidden();
});

it('shows the rider roster to admins', function () {
    $riderUser = User::factory()->create([
        'name' => 'Maya Rider',
        'email' => 'maya.rider@example.test',
    ]);
    $riderUser->assignRole('rider');

    DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'motorcycle',
        'plate_number' => 'ABC 1234',
        'status' => 'active',
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.riders'))
        ->assertOk()
        ->assertSee('Maya Rider')
        ->assertSee('maya.rider@example.test')
        ->assertSee('Motorcycle')
        ->assertSee('ABC 1234');
});

it('creates a verified rider account from the rider form', function () {
    Livewire::actingAs($this->admin)
        ->test('pages::admin.riders')
        ->set('name', 'New Rider')
        ->set('email', 'New.Rider@Example.Test')
        ->set('password', 'password123')
        ->set('vehicleType', 'bicycle')
        ->set('plateNumber', 'xyz 987')
        ->call('createRider')
        ->assertHasNoErrors();

    $riderUser = User::query()->where('email', 'new.rider@example.test')->first();

    expect($riderUser)->not->toBeNull()
        ->and($riderUser->hasRole('rider'))->toBeTrue()
        ->and($riderUser->email_verified_at)->not->toBeNull()
        ->and($riderUser->deliveryRider)->not->toBeNull()
        ->and($riderUser->deliveryRider->status)->toBe('active')
        ->and($riderUser->deliveryRider->vehicle_type)->toBe('bicycle')
        ->and($riderUser->deliveryRider->plate_number)->toBe('XYZ 987');
});

it('creates a delivery for an order that has none', function () {
    $order = Order::factory()->create();

    Livewire::actingAs($this->admin)
        ->test('pages::admin.deliveries')
        ->set('orderToCreate', (string) $order->id)
        ->call('createDelivery')
        ->assertHasNoErrors();

    $delivery = $order->fresh()->delivery;

    expect($delivery)->not->toBeNull()
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->tracking_code)->toStartWith('TRK-');
});

it('shows a rider only their own deliveries', function () {
    $riderUser = User::factory()->create();
    $riderUser->assignRole('rider');

    $rider = DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'bicycle',
        'status' => 'active',
    ]);

    $otherUser = User::factory()->create();
    $otherUser->assignRole('rider');

    $otherRider = DeliveryRider::create([
        'user_id' => $otherUser->id,
        'vehicle_type' => 'van',
        'status' => 'active',
    ]);

    $ownOrder = Order::factory()->create(['number' => 'DB-MY-FLIGHT-01']);
    Delivery::create([
        'order_id' => $ownOrder->id,
        'rider_id' => $rider->id,
        'status' => DeliveryStatus::Assigned,
        'tracking_code' => 'TRK-MYFLIGHT01',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    $otherOrder = Order::factory()->create(['number' => 'DB-OTHER-FLIGHT-01']);
    Delivery::create([
        'order_id' => $otherOrder->id,
        'rider_id' => $otherRider->id,
        'status' => DeliveryStatus::Assigned,
        'tracking_code' => 'TRK-OTHERFLIGHT01',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    $this->actingAs($riderUser)
        ->get(route('rider.deliveries'))
        ->assertOk()
        ->assertSee('DB-MY-FLIGHT-01')
        ->assertSee('TRK-MYFLIGHT01')
        ->assertDontSee('DB-OTHER-FLIGHT-01')
        ->assertDontSee('TRK-OTHERFLIGHT01');
});

it('lets a rider advance their own delivery but not another rider\'s', function () {
    $riderUser = User::factory()->create();
    $riderUser->assignRole('rider');
    $rider = DeliveryRider::create([
        'user_id' => $riderUser->id,
        'vehicle_type' => 'bicycle',
        'status' => 'active',
    ]);

    $otherUser = User::factory()->create();
    $otherUser->assignRole('rider');
    $otherRider = DeliveryRider::create([
        'user_id' => $otherUser->id,
        'vehicle_type' => 'van',
        'status' => 'active',
    ]);

    $ownOrder = Order::factory()->create();
    $ownDelivery = Delivery::create([
        'order_id' => $ownOrder->id,
        'rider_id' => $rider->id,
        'status' => DeliveryStatus::Assigned,
        'tracking_code' => 'TRK-ADVANCE01',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    $otherOrder = Order::factory()->create();
    $otherDelivery = Delivery::create([
        'order_id' => $otherOrder->id,
        'rider_id' => $otherRider->id,
        'status' => DeliveryStatus::Assigned,
        'tracking_code' => 'TRK-ADVANCE02',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    Livewire::actingAs($riderUser)
        ->test('pages::rider.deliveries')
        ->call('advanceDelivery', $ownDelivery->id)
        ->assertHasNoErrors();

    expect($ownDelivery->fresh()->status)->toBe(DeliveryStatus::Accepted);

    Livewire::actingAs($riderUser)
        ->test('pages::rider.deliveries')
        ->call('advanceDelivery', $otherDelivery->id)
        ->assertStatus(403);

    expect($otherDelivery->fresh()->status)->toBe(DeliveryStatus::Assigned);
});

it('shows delivery tracking to the customer who owns the order', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create(['number' => 'DB-TRACK-01']);

    Delivery::create([
        'order_id' => $order->id,
        'status' => DeliveryStatus::InTransit,
        'tracking_code' => 'TRK-TRACK01',
        'fee_minor' => 500,
        'cost_minor' => 0,
        'currency' => 'PHP',
    ]);

    $this->actingAs($customer)
        ->get(route('orders.delivery', $order))
        ->assertOk()
        ->assertSee('Delivery Tracking')
        ->assertSee('TRK-TRACK01')
        ->assertSee('In transit');
});

it('shows a friendly empty state when an order has no delivery yet', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();

    $this->actingAs($customer)
        ->get(route('orders.delivery', $order))
        ->assertOk()
        ->assertSee('No delivery booked yet');
});

it('forbids other customers from tracking an order delivery', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->for($customer)->create();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)
        ->get(route('orders.delivery', $order))
        ->assertForbidden();
});
