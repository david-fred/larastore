<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Inventory\Actions\GetAvailableStock;
use Illuminate\Support\Collection;

// Read model for other domains. Returns plain arrays keyed by variant ID, never Catalog models.
class LoadVariantSnapshots
{
    // Pass $lockForUpdate = true only inside a transaction that will reserve or change stock
    public function handle(array $variantIds, bool $lockForUpdate = false): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        $query = ProductVariant::whereIn('id', $variantIds)
            ->whereHas('product', fn ($query) => $query->where('active', true))
            ->with(['product.images', 'options.type']);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $variants = $query->get();

        $available = app(GetAvailableStock::class)->handle($variants->pluck('id')->all(), $lockForUpdate);

        return $variants->mapWithKeys(fn (ProductVariant $variant) => [
            $variant->id => [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'vendor_id' => $variant->product->vendor_id,
                'product_slug' => $variant->product->slug,
                'title' => $variant->product->title,
                'label' => $variant->label,
                'display_name' => $variant->display_name,
                'price_cents' => $variant->price_cents,
                'stock' => $variant->quantity,
                'available' => $available[$variant->id] ?? 0,
                'image_url' => $variant->image_url,
            ],
        ]);
    }
}
