<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ProductVariant;
use Illuminate\Support\Collection;

// Names for variants, used in history and messages. Includes inactive products, since history must stay readable.
class DescribeVariants
{
    public function handle(array $variantIds): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        return ProductVariant::with(['product', 'options.type'])
            ->whereIn('id', $variantIds)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant) => [$variant->id => $variant->display_name]);
    }
}
