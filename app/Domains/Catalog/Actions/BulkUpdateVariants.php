<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Inventory\Actions\AdjustStock;
use App\Domains\Inventory\Actions\SetStock;
use App\Domains\Inventory\Enums\StockReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BulkUpdateVariants
{
    public function handle(Collection $variants, ?int $priceCents, ?string $stockMode, ?int $stock, ?User $user = null): int
    {
        return DB::transaction(function () use ($variants, $priceCents, $stockMode, $stock, $user) {
            $updated = 0;

            foreach ($variants as $variant) {
                $changed = false;

                if ($priceCents !== null) {
                    $variant->update(['price_cents' => $priceCents]);
                    $changed = true;
                }

                if ($stock !== null && $stockMode === 'set') {
                    if (app(SetStock::class)->handle($variant->id, $stock, StockReason::BulkEdit, user: $user) !== null) {
                        $changed = true;
                    }
                }

                if ($stock !== null && $stockMode === 'add') {
                    $movement = app(AdjustStock::class)->handle(
                        $variant->id,
                        $stock,
                        StockReason::BulkEdit,
                        user: $user,
                        clamp: true,
                    );

                    if ($movement !== null) {
                        $changed = true;
                    }
                }

                if ($changed) {
                    $updated++;
                }
            }

            return $updated;
        });
    }
}
