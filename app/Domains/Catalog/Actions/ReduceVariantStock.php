<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ProductVariant;

// Takes stock for a paid order. Never takes more than is left. Must run inside a transaction.
// The Inventory domain will replace this with the stock ledger.
class ReduceVariantStock
{
    public function handle(int $variantId, int $quantity): int
    {
        $variant = ProductVariant::whereKey($variantId)->lockForUpdate()->first();

        if (! $variant) {
            return 0;
        }

        $taken = min($quantity, $variant->quantity);

        if ($taken > 0) {
            $variant->decrement('quantity', $taken);
        }

        return $taken;
    }
}
