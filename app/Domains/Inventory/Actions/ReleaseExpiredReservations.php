<?php

namespace App\Domains\Inventory\Actions;

use App\Domains\Inventory\Models\StockReservation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredReservations
{
    // Returns the IDs of the orders whose reservations were just released
    public function handle(): Collection
    {
        return DB::transaction(function () {
            $rows = DB::table('stock_reservations')
                ->where('status', StockReservation::STATUS_ACTIVE)
                ->where('expires_at', '<=', now())
                ->lockForUpdate()
                ->get(['id', 'order_id']);

            if ($rows->isEmpty()) {
                return collect();
            }

            DB::table('stock_reservations')
                ->whereIn('id', $rows->pluck('id')->all())
                ->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);

            return $rows->pluck('order_id')->unique()->values();
        });
    }
}
