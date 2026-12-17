<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Models\ConnectedAccount;
use App\Domains\Payments\Models\VendorPayout;

// Moves one seller's share to their Stripe account. Returns what happened, so callers can report it.
class TransferPayout
{
    public function handle(VendorPayout $payout): string
    {
        if ($payout->netCents() <= 0) {
            $payout->update(['status' => VendorPayout::CANCELLED]);

            return 'cancelled';
        }

        $account = ConnectedAccount::where('vendor_id', $payout->vendor_id)->first();

        if (! $account?->payouts_enabled) {
            return 'waiting';
        }

        $gateway = app(ConnectGateway::class);

        try {
            $chargeId = $gateway->latestChargeFor((string) $payout->payment_intent_id);

            $transferId = $gateway->createTransfer(
                $account->stripe_account_id,
                $payout->netCents(),
                $chargeId,
                "payout-{$payout->id}-{$payout->netCents()}",
                ['order_reference' => $payout->order_reference, 'payout_id' => (string) $payout->id],
            );

            $payout->update([
                'status' => VendorPayout::TRANSFERRED,
                'stripe_transfer_id' => $transferId,
                'failure_reason' => null,
            ]);

            return 'transferred';
        } catch (\Throwable $e) {
            report($e);

            $payout->update([
                'status' => VendorPayout::FAILED,
                'failure_reason' => mb_substr($e->getMessage(), 0, 500),
            ]);

            return 'failed';
        }
    }
}
