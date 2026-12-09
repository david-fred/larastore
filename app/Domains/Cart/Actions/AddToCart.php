<?php

namespace App\Domains\Cart\Actions;

use App\Domains\Catalog\Actions\LoadVariantSnapshots;
use Illuminate\Validation\ValidationException;

class AddToCart
{
    public function handle(int $variantId, int $quantity = 1): void
    {
        $variant = app(LoadVariantSnapshots::class)->handle([$variantId])->get($variantId);

        if (! $variant) {
            throw ValidationException::withMessages([
                'quantity' => 'This item is no longer available.',
            ]);
        }

        $cart = session('cart', []);
        $newQuantity = ($cart[$variantId] ?? 0) + $quantity;

        if ($newQuantity > $variant['available']) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$variant['available']} of {$variant['display_name']} are available right now.",
            ]);
        }

        $cart[$variantId] = $newQuantity;

        session(['cart' => $cart]);
    }
}
