<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Models\VendorPayout;
use App\Domains\Payments\Support\SplitPayout;

// Takes back the seller's share of any refunds. Works from the order's cumulative refunds, so it is safe to repeat.
class ReverseVendorPayouts
{
    public function handle(int $orderId, int $orderTotalCents, int $refundedCents): void
    {
        $gateway = app(ConnectGateway::class);

        VendorPayout::where('order_id', $orderId)
            ->whereIn('status', [VendorPayout::PENDING, VendorPayout::TRANSFERRED, VendorPayout::FAILED])
            ->get()
            ->each(function (VendorPayout $payout) use ($gateway, $orderTotalCents, $refundedCents) {
                $target = SplitPayout::share($payout->amount_cents, $refundedCents, $orderTotalCents);
                $delta = $target - $payout->reversed_cents;

                if ($delta <= 0) {
                    return;
                }

                if ($payout->status === VendorPayout::TRANSFERRED) {
                    try {
                        $gateway->createReversal(
                            (string) $payout->stripe_transfer_id,
                            $delta,
                            "reversal-{$payout->id}-{$target}",
                        );
                    } catch (\Throwable $e) {
                        // The refund itself has already succeeded. The next refund retries this amount.
                        report($e);
                        $payout->update(['failure_reason' => 'Reversal failed: '.mb_substr($e->getMessage(), 0, 400)]);

                        return;
                    }
                }

                $payout->update(['reversed_cents' => $target]);
            });
    }
}
