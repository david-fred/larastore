<?php

namespace App\Domains\Catalog\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BulkUpdateVariants
{
    public function handle(Collection $variants, ?int $priceCents, ?string $stockMode, ?int $stock): int
    {
        return DB::transaction(function () use ($variants, $priceCents, $stockMode, $stock) {
            $updated = 0;

            foreach ($variants as $variant) {
                $attributes = [];

                if ($priceCents !== null) {
                    $attributes['price_cents'] = $priceCents;
                }

                if ($stock !== null && $stockMode === 'set') {
                    $attributes['quantity'] = max(0, $stock);
                }

                if ($stock !== null && $stockMode === 'add') {
                    $attributes['quantity'] = max(0, $variant->quantity + $stock);
                }

                if ($attributes) {
                    $variant->update($attributes);
                    $updated++;
                }
            }

            return $updated;
        });
    }
}
