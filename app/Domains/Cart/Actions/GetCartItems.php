<?php

namespace App\Domains\Cart\Actions;

use App\Domains\Catalog\Models\ProductVariant;
use App\Support\Money;

class GetCartItems
{
    public function handle(): array
    {
        $cart = session('cart', []);

        if (empty($cart)) {
            return ['items' => [], 'subtotal' => Money::toDecimal(0)];
        }

        $variants = ProductVariant::whereIn('id', array_keys($cart))
            ->whereHas('product', fn ($query) => $query->where('active', true))
            ->with(['product.images', 'options.type'])
            ->get();

        // Drop entries for variants that were deleted or whose product is inactive
        session(['cart' => array_intersect_key($cart, $variants->pluck('id')->flip()->all())]);

        $lines = $variants->map(fn (ProductVariant $variant) => [
            'variant' => $variant,
            'quantity' => $cart[$variant->id],
        ]);

        $items = $lines->map(function (array $line) {
            /** @var ProductVariant $variant */
            $variant = $line['variant'];
            $quantity = $line['quantity'];

            return [
                'variant_id' => $variant->id,
                'product_slug' => $variant->product->slug,
                'title' => $variant->product->title,
                'label' => $variant->label,
                'price' => Money::toDecimal($variant->price_cents),
                'quantity' => $quantity,
                'stock' => $variant->quantity,
                'image' => $variant->image_url,
                'line_total' => Money::toDecimal($variant->price_cents * $quantity),
            ];
        })->values();

        // Summed in cents, converted to a dollar string once, for display only
        $subtotalCents = $lines->sum(fn (array $line) => $line['variant']->price_cents * $line['quantity']);

        return [
            'items' => $items,
            'subtotal' => Money::toDecimal($subtotalCents),
        ];
    }
}
