<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Orders\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrderFromCart
{
    public function handle(User $user): Order
    {
        $cart = session('cart', []);

        if (empty($cart)) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        return DB::transaction(function () use ($user, $cart) {
            $variants = ProductVariant::whereIn('id', array_keys($cart))
                ->whereHas('product', fn ($query) => $query->where('active', true))
                ->with('product')
                ->lockForUpdate()
                ->get();

            $order = Order::create([
                'user_id' => $user->id,
                'reference' => 'LS-'.strtoupper(Str::random(8)),
                'total_cents' => 0,
            ]);

            $totalCents = 0;

            foreach ($variants as $variant) {
                $quantity = $cart[$variant->id];

                if ($quantity > $variant->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => "Only {$variant->quantity} of {$variant->display_name} in stock.",
                    ]);
                }

                // Snapshot the cents, so later price changes never alter this order
                $order->items()->create([
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->id,
                    'title' => $variant->product->title,
                    'variant_label' => $variant->label,
                    'price_cents' => $variant->price_cents,
                    'quantity' => $quantity,
                ]);

                $totalCents += $variant->price_cents * $quantity;
            }

            if ($order->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'cart' => 'None of the items in your cart are available.',
                ]);
            }

            $order->update(['total_cents' => $totalCents]);

            return $order->load('items');
        });
    }
}
