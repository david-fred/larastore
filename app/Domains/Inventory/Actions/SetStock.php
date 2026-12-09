<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Inventory\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Moves a variant to a target balance. The change is worked out from the locked balance, not a stale copy.
class SetStock
{
    public function handle(
        int $variantId,
        int $target,
        StockReason $reason,
        ?string $reference = null,
        ?string $note = null,
        ?User $user = null,
    ): ?StockMovement {
        return DB::transaction(function () use ($variantId, $target, $reason, $reference, $note, $user) {
            $current = (int) DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->value('quantity');

            return app(AdjustStock::class)->handle(
                $variantId,
                max(0, $target) - $current,
                $reason,
                $reference,
                $note,
                $user,
            );
        });
    }
}
