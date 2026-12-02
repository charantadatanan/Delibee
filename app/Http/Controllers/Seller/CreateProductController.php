<?php

namespace App\Http\Controllers\Seller;

use App\Actions\StoreProductPhotos;
use App\Enums\BusinessStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a product from the "Add New Product" form on the seller inventory
 * page. The form is a normal multipart POST so photos land on the public disk
 * directly instead of going through Livewire's S3 temporary upload path.
 */
class CreateProductController extends Controller
{
    public function store(Request $request, StoreProductPhotos $storeProductPhotos): RedirectResponse
    {
        $business = $request->user()?->sellerBusiness();

        abort_unless($business !== null && $business->status === BusinessStatus::Active, 403);

        Gate::authorize('create', Product::class);
        Gate::authorize('update', $business);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:4000'],
            'price' => ['required', 'numeric', 'min:0'],
            'stock' => ['required', 'integer', 'min:0'],
            'category' => [
                'required',
                'string',
                Rule::exists('categories', 'slug')->where('is_active', true),
            ],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $photos = array_values($request->file('photos', []));
        $totalBytes = collect($photos)->sum(fn ($file): int => (int) $file->getSize());

        if ($totalBytes > 20 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'photos' => 'The selected photos are too large together. Keep the total under 20 MB.',
            ]);
        }

        $category = Category::query()
            ->active()
            ->where('slug', $validated['category'])
            ->firstOrFail();

        $product = DB::transaction(function () use ($business, $category, $validated, $photos, $storeProductPhotos): Product {
            $product = Product::create([
                'business_id' => $business->id,
                'category_id' => $category->id,
                'name' => $validated['name'],
                'slug' => $this->uniqueSlug($validated['name']),
                'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
                'price_minor' => Money::toMinor($validated['price'], $business->currency),
                'currency' => $business->currency,
                'stock' => (int) $validated['stock'],
                'status' => ProductStatus::Active,
            ]);

            $storeProductPhotos->handle($product, $photos);

            return $product;
        });

        return back()->with('status', $product->name.' is now live.');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';

        do {
            $slug = $base.'-'.Str::lower(Str::random(4));
        } while (Product::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
