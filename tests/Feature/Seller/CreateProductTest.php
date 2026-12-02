<?php

use App\Enums\ProductStatus;
use App\Models\Business;
use App\Models\Category;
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

function createProductShop(): array
{
    $seller = User::factory()->create();
    $seller->assignRole('seller');

    $business = Business::factory()->for($seller, 'owner')->create();

    return [$seller, $business];
}

it('creates a product with its photos', function () {
    [$seller, $business] = createProductShop();
    $category = Category::factory()->create(['is_active' => true]);

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.store'), [
            'name' => 'Golden Mangoes',
            'description' => 'Sweet and ripe.',
            'price' => '149.50',
            'stock' => 25,
            'category' => $category->slug,
            'photos' => [
                UploadedFile::fake()->image('mango-front.jpg'),
                UploadedFile::fake()->image('mango-side.png'),
            ],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $product = Product::query()->sole();

    expect($product->business_id)->toBe($business->id)
        ->and($product->category_id)->toBe($category->id)
        ->and($product->name)->toBe('Golden Mangoes')
        ->and($product->description)->toBe('Sweet and ripe.')
        ->and($product->price_minor)->toBe(14950)
        ->and($product->currency)->toBe($business->currency)
        ->and($product->stock)->toBe(25)
        ->and($product->status)->toBe(ProductStatus::Active)
        ->and($product->slug)->toStartWith('golden-mangoes-');

    $images = $product->images()->get();

    expect($images)->toHaveCount(2)
        ->and($images->pluck('position')->all())->toBe([0, 1]);

    foreach ($images as $image) {
        expect($image->alt_text)->toBeNull();
        Storage::disk('public')->assertExists($image->path);
    }
});

it('creates a product without photos', function () {
    [$seller, $business] = createProductShop();
    $category = Category::factory()->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.store'), [
            'name' => 'Wild Honey',
            'price' => '10',
            'stock' => 3,
            'category' => $category->slug,
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    $product = Product::query()->sole();

    expect($product->business_id)->toBe($business->id)
        ->and($product->description)->toBeNull()
        ->and($product->images()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('stores no product or photos when validation fails', function () {
    [$seller] = createProductShop();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.store'), [
            'name' => '',
            'price' => '-5',
            'stock' => '-1',
            'category' => 'missing-category',
            'photos' => [UploadedFile::fake()->create('payload.pdf', 25, 'application/pdf')],
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasErrors(['name', 'price', 'stock', 'category', 'photos.0']);

    expect(Product::query()->count())->toBe(0)
        ->and(ProductImage::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('reopens the create form with old input after validation fails', function () {
    [$seller] = createProductShop();
    $category = Category::factory()->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->followingRedirects()
        ->post(route('seller.products.store'), [
            'name' => 'Golden Mangoes',
            'price' => '-5',
            'stock' => 1,
            'category' => $category->slug,
        ])
        ->assertOk()
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="photos[]"', false)
        ->assertSee('value="Golden Mangoes"', false)
        ->assertSee('The price field must be at least 0.');
});

it('rejects an inactive category', function () {
    [$seller] = createProductShop();
    $category = Category::factory()->create(['is_active' => false]);

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.store'), [
            'name' => 'Hidden Mangoes',
            'price' => '10',
            'stock' => 1,
            'category' => $category->slug,
        ])
        ->assertRedirect(route('seller.products'))
        ->assertSessionHasErrors('category');

    expect(Product::query()->count())->toBe(0);
});

it('does not let a suspended seller create a product', function () {
    $seller = User::factory()->create();
    $seller->assignRole('seller');
    Business::factory()->for($seller, 'owner')->suspended()->create();

    $category = Category::factory()->create();

    $this->actingAs($seller)
        ->from(route('seller.products'))
        ->post(route('seller.products.store'), [
            'name' => 'Should Not Exist',
            'price' => '10',
            'stock' => 1,
            'category' => $category->slug,
        ])
        ->assertForbidden();

    expect(Product::query()->count())->toBe(0);
});
