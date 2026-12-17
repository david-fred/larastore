<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Catalog\Actions\LoadVariantSnapshots;
use App\Domains\Inventory\Actions\ReserveStock;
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
            // Locked snapshots: nobody can reserve the same stock between this check and the reservation below
            $variants = app(LoadVariantSnapshots::class)->handle(array_keys($cart), lockForUpdate: true);

            $order = Order::create([
                'user_id' => $user->id,
                'reference' => 'LS-'.strtoupper(Str::random(8)),
                'total_cents' => 0,
            ]);

            $totalCents = 0;
            $reservations = [];

            foreach ($variants as $variant) {
                $quantity = $cart[$variant['id']];

                if ($quantity > $variant['available']) {
                    throw ValidationException::withMessages([
                        'cart' => "Only {$variant['available']} of {$variant['display_name']} available right now.",
                    ]);
                }

                // Snapshot the title, label, cents and seller, so later changes never alter this order
                $order->items()->create([
                    'product_id' => $variant['product_id'],
                    'product_variant_id' => $variant['id'],
                    'vendor_id' => $variant['vendor_id'],
                    'title' => $variant['title'],
                    'variant_label' => $variant['label'],
                    'price_cents' => $variant['price_cents'],
                    'quantity' => $quantity,
                ]);

                $reservations[$variant['id']] = $quantity;
                $totalCents += $variant['price_cents'] * $quantity;
            }

            if ($order->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'cart' => 'None of the items in your cart are available.',
                ]);
            }

            $order->update(['total_cents' => $totalCents]);

            // Held until payment, or until the checkout expires
            app(ReserveStock::class)->handle($order->id, $reservations);

            return $order->load('items');
        });
    }
}
