<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Inventory\Models\StockReservation;
use Illuminate\Support\Facades\DB;

// The sale itself is recorded by AdjustStock. This only closes the reservation.
class FulfilReservations
{
    public function handle(int $orderId): void
    {
        DB::table('stock_reservations')
            ->where('order_id', $orderId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->update(['status' => StockReservation::STATUS_FULFILLED, 'updated_at' => now()]);
    }
}
