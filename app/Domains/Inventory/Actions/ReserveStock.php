<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Inventory\Models\StockReservation;

// Holds stock for an order. Call inside the transaction that checked availability.
class ReserveStock
{
    // $quantities maps variant ID to quantity
    public function handle(int $orderId, array $quantities): void
    {
        $expiresAt = now()->addMinutes((int) config('store.reservation_minutes'));

        foreach ($quantities as $variantId => $quantity) {
            StockReservation::create([
                'order_id' => $orderId,
                'product_variant_id' => $variantId,
                'quantity' => $quantity,
                'status' => StockReservation::STATUS_ACTIVE,
                'expires_at' => $expiresAt,
            ]);
        }
    }
}
