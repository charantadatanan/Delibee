<?php

use App\Models\Business;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Storage::fake('public');
});

function sellerWithShop(): array
{
    $seller = User::factory()->create();
    $seller->assignRole('seller');

    $business = Business::factory()->for($seller, 'owner')->create();

    return [$seller, $business];
}

it('lets a seller upload one photo to their own product', function () {
    [$seller, $business] = sellerWithShop();
    $product = Product::factory()->for($business)->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.photos.store', $product), [
            'photos' => [UploadedFile::fake()->image('mango.jpg', 800, 600)],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $image = $product->images()->sole();

    expect($image->position)->toBe(0)
        ->and($image->alt_text)->toBeNull();

    Storage::disk('public')->assertExists($image->path);
});

it('appends multiple uploads after existing photos in sequential positions', function () {
    [$seller, $business] = sellerWithShop();
    $product = Product::factory()->for($business)->create();

    $existing = ProductImage::factory()->for($product)->create(['position' => 0]);
    Storage::disk('public')->put($existing->path, 'existing image');

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.photos.store', $product), [
            'photos' => [
                UploadedFile::fake()->image('front.jpg'),
                UploadedFile::fake()->image('side.png'),
                UploadedFile::fake()->image('back.webp'),
            ],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasNoErrors();

    $images = $product->images()->get();

    expect($images)->toHaveCount(4)
        ->and($images->pluck('position')->all())->toBe([0, 1, 2, 3]);

    foreach ($images as $image) {
        Storage::disk('public')->assertExists($image->path);
    }
});

it('does not let another seller upload to a product they do not own', function () {
    [$seller] = sellerWithShop();

    [, $otherBusiness] = sellerWithShop();
    $otherProduct = Product::factory()->for($otherBusiness)->create();

    $this->actingAs($seller)
        ->post(route('seller.products.photos.store', $otherProduct), [
            'photos' => [UploadedFile::fake()->image('sneaky.jpg')],
        ])
        ->assertNotFound();

    expect(ProductImage::query()->count())->toBe(0)
        ->and($otherProduct->images()->count())->toBe(0);
});

it('rejects a non-image file', function () {
    [$seller, $business] = sellerWithShop();
    $product = Product::factory()->for($business)->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.photos.store', $product), [
            'photos' => [UploadedFile::fake()->create('payload.php', 10, 'application/x-php')],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasErrors('photos.0');

    expect(ProductImage::query()->count())->toBe(0);
});

it('requires at least one photo', function () {
    [$seller, $business] = sellerWithShop();
    $product = Product::factory()->for($business)->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.photos.store', $product), [])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasErrors('photos');

    expect(ProductImage::query()->count())->toBe(0);
});

it('caps a product at ten photos', function () {
    [$seller, $business] = sellerWithShop();
    $product = Product::factory()->for($business)->create();

    ProductImage::factory()->count(10)->for($product)->sequence(
        fn ($sequence) => ['position' => $sequence->index],
    )->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.photos.store', $product), [
            'photos' => [UploadedFile::fake()->image('extra.jpg')],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasErrors('photos');

    expect($product->images()->count())->toBe(10);
});
