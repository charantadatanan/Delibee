<?php

namespace App\Http\Controllers\Seller;

use App\Actions\StoreProductPhotos;
use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Accepts product photos as a normal multipart form. Deliberately avoids
 * Livewire's temporary S3 upload path: the Cloud bucket has no CORS and
 * Livewire refuses multiple files on an S3 temp disk. Storage lives in the
 * shared StoreProductPhotos action.
 */
class ProductPhotoController extends Controller
{
    public function store(
        Request $request,
        Product $product,
        StoreProductPhotos $storeProductPhotos,
    ): RedirectResponse {
        $business = $request->user()?->sellerBusiness();

        abort_unless($business !== null && $product->business_id === $business->id, 404);

        Gate::authorize('update', $product);

        $request->validate([
            'photos' => ['required', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $files = array_values($request->file('photos', []));
        $totalBytes = collect($files)->sum(fn ($file): int => (int) $file->getSize());

        if ($totalBytes > 20 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'photos' => 'The selected photos are too large together. Keep the total under 20 MB.',
            ]);
        }

        $remaining = max(0, 10 - $product->images()->count());

        if (count($files) > $remaining) {
            throw ValidationException::withMessages([
                'photos' => $remaining === 0
                    ? 'This product already has 10 photos.'
                    : 'You can add '.$remaining.' more '.Str::plural('photo', $remaining).' to this product.',
            ]);
        }

        $count = DB::transaction(fn (): int => $storeProductPhotos->handle($product, $files));

        return back()->with(
            'status',
            $count.' '.Str::plural('photo', $count).' added to '.$product->name.'.',
        );
    }
}
