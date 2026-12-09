<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Inventory\Actions\ReleaseExpiredReservations;
use App\Domains\Orders\Models\Order;

// Releases stock held by abandoned checkouts, and marks their pending orders expired
class ExpirePendingOrders
{
    public function handle(): int
    {
        $orderIds = app(ReleaseExpiredReservations::class)->handle();

        if ($orderIds->isEmpty()) {
            return 0;
        }

        return Order::whereIn('id', $orderIds)
            ->where('status', 'pending')
            ->update(['status' => 'expired']);
    }
}
