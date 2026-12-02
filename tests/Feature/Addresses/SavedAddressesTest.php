<?php

use App\Models\Business;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\UserAddress;
use Livewire\Livewire;

function makeSavedAddress(User $user, array $attributes = []): UserAddress
{
    return $user->addresses()->create(array_merge([
        'label' => 'Home',
        'recipient_name' => $user->name,
        'phone' => '+63 900 000 0000',
        'line1' => '12 Market Street',
        'line2' => null,
        'city' => 'Quezon City',
        'state' => 'Metro Manila',
        'postal_code' => '1100',
        'country' => 'PH',
        'is_default' => false,
    ], $attributes));
}

function addProductToHoneyPot(User $user): Product
{
    $business = Business::factory()->create();
    $product = Product::factory()->for($business)->create(['stock' => 10]);

    CartItem::factory()->for($user)->for($product)->create(['quantity' => 1]);

    return $product;
}

it('lets a user save several addresses with exactly one default', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::addresses')
        ->call('openCreate')
        ->set('label', 'Home')
        ->set('recipient_name', 'Cora Customer')
        ->set('phone', '+63 900 000 0000')
        ->set('line1', '12 Market Street')
        ->set('city', 'Quezon City')
        ->set('state', 'Metro Manila')
        ->set('postal_code', '1100')
        ->set('country', 'ph')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test('pages::addresses')
        ->call('openCreate')
        ->set('label', 'Work')
        ->set('recipient_name', 'Cora Customer')
        ->set('phone', '+63 917 555 1234')
        ->set('line1', '9 Hive Lane')
        ->set('city', 'Cebu City')
        ->set('country', 'PH')
        ->call('save')
        ->assertHasNoErrors();

    $addresses = $user->addresses()->get();

    expect($addresses)->toHaveCount(2)
        ->and($addresses->where('is_default', true))->toHaveCount(1)
        ->and($addresses->firstWhere('label', 'Home')->is_default)->toBeTrue()
        ->and($addresses->firstWhere('label', 'Work')->is_default)->toBeFalse()
        ->and($addresses->firstWhere('label', 'Home')->country)->toBe('PH')
        ->and($addresses->firstWhere('label', 'Home')->line2)->toBeNull();
});

it('switches the default address so only one stays default', function () {
    $user = User::factory()->create();

    $home = makeSavedAddress($user, ['label' => 'Home', 'is_default' => true]);
    $work = makeSavedAddress($user, ['label' => 'Work']);

    $this->actingAs($user);

    Livewire::test('pages::addresses')
        ->call('setDefault', $work->id)
        ->assertHasNoErrors();

    expect($home->fresh()->is_default)->toBeFalse()
        ->and($work->fresh()->is_default)->toBeTrue()
        ->and($user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('promotes the oldest remaining address when the default is deleted', function () {
    $user = User::factory()->create();

    $home = makeSavedAddress($user, ['label' => 'Home', 'is_default' => true]);
    $work = makeSavedAddress($user, ['label' => 'Work']);
    $studio = makeSavedAddress($user, ['label' => 'Studio']);

    $this->actingAs($user);

    Livewire::test('pages::addresses')
        ->call('delete', $home->id)
        ->assertHasNoErrors();

    expect($home->fresh())->toBeNull()
        ->and($work->fresh()->is_default)->toBeTrue()
        ->and($studio->fresh()->is_default)->toBeFalse()
        ->and($user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('leaves the existing default alone when a non-default address is deleted', function () {
    $user = User::factory()->create();

    $home = makeSavedAddress($user, ['label' => 'Home', 'is_default' => true]);
    $work = makeSavedAddress($user, ['label' => 'Work']);

    $this->actingAs($user);

    Livewire::test('pages::addresses')
        ->call('delete', $work->id)
        ->assertHasNoErrors();

    expect($home->fresh()->is_default)->toBeTrue()
        ->and($user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('lists saved addresses at checkout, fills the form from the selected one and snapshots it on the order', function () {
    $user = User::factory()->create(['name' => 'Buyer Bee']);

    $home = makeSavedAddress($user, [
        'label' => 'Home',
        'recipient_name' => 'Cora Customer',
        'phone' => '+63 917 555 1234',
        'line1' => '12 Market Street',
        'line2' => 'Unit 4B',
        'city' => 'Quezon City',
        'state' => 'Metro Manila',
        'postal_code' => '1100',
        'country' => 'PH',
        'is_default' => true,
    ]);

    $work = makeSavedAddress($user, [
        'label' => 'Work',
        'recipient_name' => 'Cora at Work',
        'phone' => '+63 918 222 3333',
        'line1' => '88 Office Road',
        'line2' => 'Floor 5',
        'city' => 'Makati City',
        'state' => 'Metro Manila',
        'postal_code' => '1200',
        'country' => 'PH',
    ]);

    addProductToHoneyPot($user);

    $this->actingAs($user);

    Livewire::test('pages::checkout')
        ->assertSee('Saved addresses')
        ->assertSet('selectedAddressId', (string) $home->id)
        ->assertSet('name', 'Cora Customer')
        ->assertSet('line1', '12 Market Street')
        ->assertSet('line2', 'Unit 4B')
        ->assertSet('city', 'Quezon City')
        ->set('selectedAddressId', (string) $work->id)
        ->assertSet('name', 'Cora at Work')
        ->assertSet('phone', '+63 918 222 3333')
        ->assertSet('line1', '88 Office Road')
        ->assertSet('line2', 'Floor 5')
        ->assertSet('city', 'Makati City')
        ->assertSet('state', 'Metro Manila')
        ->assertSet('postalCode', '1200')
        ->assertSet('country', 'PH')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->firstOrFail();

    expect($order->shipping_address)->toMatchArray([
        'name' => 'Cora at Work',
        'line1' => '88 Office Road',
        'line2' => 'Floor 5',
        'city' => 'Makati City',
        'state' => 'Metro Manila',
        'postal_code' => '1200',
        'country' => 'PH',
        'phone' => '+63 918 222 3333',
    ]);
});

it('saves a new default address at checkout when the buyer opts in', function () {
    $user = User::factory()->create(['name' => 'Cora Customer']);

    addProductToHoneyPot($user);

    $this->actingAs($user);

    Livewire::test('pages::checkout')
        ->assertSet('saveAddress', true)
        ->set('name', 'Cora Customer')
        ->set('phone', '+63 917 555 1234')
        ->set('line1', '9 Hive Lane')
        ->set('line2', '')
        ->set('city', 'Cebu City')
        ->set('state', 'Cebu')
        ->set('postalCode', '6000')
        ->set('country', 'ph')
        ->set('saveAddress', true)
        ->set('addressLabel', 'Work')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $address = $user->addresses()->sole();

    expect($address->label)->toBe('Work')
        ->and($address->recipient_name)->toBe('Cora Customer')
        ->and($address->line1)->toBe('9 Hive Lane')
        ->and($address->line2)->toBeNull()
        ->and($address->state)->toBe('Cebu')
        ->and($address->country)->toBe('PH')
        ->and($address->is_default)->toBeTrue();

    $order = Order::query()->firstOrFail();

    expect($order->shipping_address)->toMatchArray([
        'name' => 'Cora Customer',
        'line1' => '9 Hive Lane',
        'city' => 'Cebu City',
        'postal_code' => '6000',
        'country' => 'PH',
    ]);
});

it('does not save an address when checkout validation fails', function () {
    $user = User::factory()->create();

    addProductToHoneyPot($user);

    $this->actingAs($user);

    Livewire::test('pages::checkout')
        ->set('saveAddress', true)
        ->set('name', '')
        ->call('placeOrder')
        ->assertHasErrors(['name']);

    expect($user->addresses()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(0);
});

it('will not select another user\'s saved address at checkout', function () {
    $owner = User::factory()->create();
    $foreign = makeSavedAddress($owner, [
        'line1' => '1 Foreign Street',
        'city' => 'Hidden City',
        'is_default' => true,
    ]);

    $buyer = User::factory()->create(['name' => 'Buyer Bee']);

    addProductToHoneyPot($buyer);

    $this->actingAs($buyer);

    Livewire::test('pages::checkout')
        ->set('selectedAddressId', (string) $foreign->id)
        ->assertSet('selectedAddressId', '')
        ->assertSet('name', 'Buyer Bee')
        ->assertSet('line1', '')
        ->assertSet('city', '');
});

it('will not let another user edit, delete or default a saved address', function () {
    $owner = User::factory()->create();
    $foreign = makeSavedAddress($owner, ['is_default' => true]);

    $buyer = User::factory()->create();

    $this->actingAs($buyer);

    Livewire::test('pages::addresses')->call('openEdit', $foreign->id)->assertStatus(404);
    Livewire::test('pages::addresses')->call('setDefault', $foreign->id)->assertStatus(404);
    Livewire::test('pages::addresses')->call('delete', $foreign->id)->assertStatus(404);

    expect($foreign->fresh())->not->toBeNull()
        ->and($foreign->fresh()->is_default)->toBeTrue();
});
