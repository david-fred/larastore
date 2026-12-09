<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Catalog\Actions\DescribeVariants;
use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Inventory\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// The only place a variant's stock quantity changes. Every caller goes through here.
class AdjustStock
{
    public function handle(
        int $variantId,
        int $change,
        StockReason $reason,
        ?string $reference = null,
        ?string $note = null,
        ?User $user = null,
        bool $clamp = false,
        bool $allowNegative = false,
    ): ?StockMovement {
        return DB::transaction(function () use ($variantId, $change, $reason, $reference, $note, $user, $clamp, $allowNegative) {
            // Lock first, so the balance we read is the balance we change.
            // Query builder has no whereKey(), so the primary key is named explicitly.
            $current = DB::table('product_variants')->where('id', $variantId)->lockForUpdate()->value('quantity');

            if ($current === null) {
                throw ValidationException::withMessages([
                    'quantity' => "Variant #{$variantId} no longer exists.",
                ]);
            }

            $current = (int) $current;

            // A bulk "adjust by" can ask for more than is left. Clamp to zero instead of failing.
            if ($clamp && $change < 0) {
                $change = max($change, -$current);
            }

            if ($change === 0) {
                return null;
            }

            $after = $current + $change;

            if ($after < 0 && ! $allowNegative) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$current} left in stock.",
                ]);
            }

            if ($after < 0) {
                // Stripe has already taken payment for more than we hold. Record it, and flag it for review.
                Log::critical('Stock went negative', [
                    'variant_id' => $variantId,
                    'balance' => $after,
                    'reference' => $reference,
                ]);
            }

            DB::table('product_variants')->where('id', $variantId)->update(['quantity' => $after]);

            $name = app(DescribeVariants::class)->handle([$variantId])->get($variantId, "Variant #{$variantId}");

            return StockMovement::create([
                'product_variant_id' => $variantId,
                'variant_name' => $name,
                'quantity_change' => $change,
                'quantity_after' => $after,
                'reason' => $reason,
                'reference' => $reference,
                'note' => $note,
                'user_id' => $user?->id,
            ]);
        });
    }
}
