<?php

namespace App\Actions;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Writes product photos straight to the public disk and records them in
 * product_images. Used by both the create-product form and the per-product
 * "Add image" form, which are normal multipart submissions rather than
 * Livewire temporary uploads (the Cloud bucket has no CORS).
 */
class StoreProductPhotos
{
    /**
     * Store the uploads after any photos already on the product and return
     * how many were saved. If a file or row fails partway through, the files
     * already written by this call are removed before the error propagates.
     *
     * @param  array<int, UploadedFile>  $files
     */
    public function handle(Product $product, array $files): int
    {
        $files = array_values($files);

        $position = ((int) ($product->images()->max('position') ?? -1)) + 1;
        $stored = [];

        try {
            foreach ($files as $file) {
                $path = $file->store('products', 'public');

                if ($path === false) {
                    throw new RuntimeException('The photo could not be stored.');
                }

                $stored[] = $path;

                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'alt_text' => null,
                    'position' => $position++,
                ]);
            }
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($stored);

            throw $exception;
        }

        return count($files);
    }
}
