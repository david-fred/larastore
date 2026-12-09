<?php

namespace App\Domains\Inventory\Actions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Stock that can still be sold: on-hand minus reservations that have not expired.
// An expired reservation stops counting here at once, even before the expiry job runs.
class GetAvailableStock
{
    // Pass $lock = true inside a transaction that is about to reserve stock
    public function handle(array $variantIds, bool $lock = false): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        $onHand = DB::table('product_variants')->whereIn('id', $variantIds)->pluck('quantity', 'id');

        $reservedQuery = DB::table('stock_reservations')
            ->whereIn('product_variant_id', $variantIds)
            ->where('status', 'active')
            ->where('expires_at', '>', now());

        if ($lock) {
            $reservedQuery->lockForUpdate();
        }

        $reserved = $reservedQuery
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, SUM(quantity) as total')
            ->pluck('total', 'product_variant_id');

        return $onHand->map(fn ($quantity, $id) => max(0, (int) $quantity - (int) ($reserved[$id] ?? 0)));
    }
}
