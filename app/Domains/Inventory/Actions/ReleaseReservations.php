<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Inventory\Models\StockReservation;
use Illuminate\Support\Facades\DB;

class ReleaseReservations
{
    public function handle(int $orderId): void
    {
        DB::table('stock_reservations')
            ->where('order_id', $orderId)
            ->where('status', StockReservation::STATUS_ACTIVE)
            ->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
    }
}
