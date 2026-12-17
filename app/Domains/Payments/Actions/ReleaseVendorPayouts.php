<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Models\VendorPayout;

// Called when an order ships. Marks its payouts ready, then pays every seller who can be paid now.
class ReleaseVendorPayouts
{
    public function handle(int $orderId): array
    {
        VendorPayout::where('order_id', $orderId)
            ->where('status', VendorPayout::PENDING)
            ->whereNull('ready_at')
            ->update(['ready_at' => now()]);

        $counts = ['transferred' => 0, 'waiting' => 0, 'failed' => 0, 'cancelled' => 0];
        $transfer = app(TransferPayout::class);

        VendorPayout::where('order_id', $orderId)
            ->whereIn('status', [VendorPayout::PENDING, VendorPayout::FAILED])
            ->whereNotNull('ready_at')
            ->get()
            ->each(function (VendorPayout $payout) use ($transfer, &$counts) {
                $counts[$transfer->handle($payout)]++;
            });

        return $counts;
    }
}
