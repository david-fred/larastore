<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Orders\Models\Order;
use App\Domains\Payments\Actions\ReleaseVendorPayouts;
use Illuminate\Validation\ValidationException;

class MarkOrderShipped
{
    public function handle(Order $order): Order
    {
        if (! in_array($order->status, ['paid', 'partially_refunded'], true) || $order->shipped_at !== null) {
            throw ValidationException::withMessages([
                'status' => 'Only paid orders that have not shipped can be marked as shipped.',
            ]);
        }

        $order->update(['shipped_at' => now()]);

        // Sellers are paid once the goods are on their way, so the money never moves ahead of delivery
        app(ReleaseVendorPayouts::class)->handle($order->id);

        return $order;
    }
}
