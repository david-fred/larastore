<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ProductVariationOption;
use Illuminate\Support\Facades\Storage;

class SyncOptionImages
{
    public function handle(ProductVariationOption $option, array $paths): void
    {
        // Every new photo is re-encoded as WebP before it is stored
        $paths = collect($paths)
            ->filter()
            ->map(fn (string $path) => app(ConvertImageToWebp::class)->handle($path))
            ->values();

        $option->loadMissing('type');

        // Remove photos that were deleted from this option
        $option->images()
            ->whereNotIn('path', $paths->all())
            ->get()
            ->each(function ($image) {
                Storage::disk('public')->delete($image->path);
                $image->delete();
            });

        foreach ($paths as $order => $path) {
            $option->images()->updateOrCreate(
                ['path' => $path],
                [
                    'product_id' => $option->type->product_id,
                    'sort_order' => $order,
                ],
            );
        }
    }
}
