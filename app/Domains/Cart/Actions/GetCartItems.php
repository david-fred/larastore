<?php

namespace App\Domains\Cart\Actions;

use App\Domains\Catalog\Actions\LoadVariantSnapshots;
use App\Support\Money;

class GetCartItems
{
    public function handle(): array
    {
        $cart = session('cart', []);

        if (empty($cart)) {
            return ['items' => [], 'subtotal' => Money::toDecimal(0)];
        }

        $variants = app(LoadVariantSnapshots::class)->handle(array_keys($cart));

        // Drop entries for variants that were deleted or whose product is inactive
        session(['cart' => array_intersect_key($cart, $variants->all())]);

        $items = $variants->map(fn (array $variant) => [
            'variant_id' => $variant['id'],
            'product_slug' => $variant['product_slug'],
            'title' => $variant['title'],
            'label' => $variant['label'],
            'price' => Money::toDecimal($variant['price_cents']),
            'quantity' => $cart[$variant['id']],
            'stock' => $variant['available'],
            'image' => $variant['image_url'],
            'line_total' => Money::toDecimal($variant['price_cents'] * $cart[$variant['id']]),
        ])->values();

        // Summed in cents, converted to a dollar string once, for display only
        $subtotalCents = $variants->sum(fn (array $variant) => $variant['price_cents'] * $cart[$variant['id']]);

        return [
            'items' => $items,
            'subtotal' => Money::toDecimal($subtotalCents),
        ];
    }
}
