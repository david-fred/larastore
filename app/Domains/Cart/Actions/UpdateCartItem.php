<?php

namespace App\Domains\Cart\Actions;

use App\Domains\Catalog\Actions\LoadVariantSnapshots;
use Illuminate\Validation\ValidationException;

class UpdateCartItem
{
    public function handle(int $variantId, int $quantity): void
    {
        $cart = session('cart', []);

        if ($quantity === 0) {
            unset($cart[$variantId]);
            session(['cart' => $cart]);

            return;
        }

        $variant = app(LoadVariantSnapshots::class)->handle([$variantId])->get($variantId);

        if (! $variant) {
            throw ValidationException::withMessages([
                'quantity' => 'This item is no longer available.',
            ]);
        }

        if ($quantity > $variant['stock']) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$variant['stock']} of {$variant['display_name']} are in stock.",
            ]);
        }

        $cart[$variantId] = $quantity;

        session(['cart' => $cart]);
    }
}
