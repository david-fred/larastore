<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Models\VendorPayout;

// Called when a seller's payouts become enabled. Pays every shipped order that was waiting for them.
class ProcessReadyPayouts
{
    public function handle(int $vendorId): void
    {
        $transfer = app(TransferPayout::class);

        VendorPayout::where('vendor_id', $vendorId)
            ->whereIn('status', [VendorPayout::PENDING, VendorPayout::FAILED])
            ->whereNotNull('ready_at')
            ->get()
            ->each(fn (VendorPayout $payout) => $transfer->handle($payout));
    }
}
