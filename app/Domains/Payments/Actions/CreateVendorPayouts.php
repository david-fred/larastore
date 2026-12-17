<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Models\VendorPayout;
use App\Domains\Payments\Support\SplitPayout;
use App\Domains\Vendors\Actions\GetVendorTerms;

// Records what each seller is owed for a paid order. Runs inside the transaction that marks the order paid.
class CreateVendorPayouts
{
    // $grossByVendor maps each seller ID to the gross cents of that seller's items on the order
    public function handle(int $orderId, string $orderReference, ?string $paymentIntentId, array $grossByVendor): void
    {
        foreach ($grossByVendor as $vendorId => $grossCents) {
            $terms = app(GetVendorTerms::class)->handle((int) $vendorId);
            $commission = SplitPayout::commission((int) $grossCents, $terms['commission_bps']);

            // firstOrCreate: a repeated webhook never changes a payout that already exists
            VendorPayout::firstOrCreate(
                ['order_id' => $orderId, 'vendor_id' => (int) $vendorId],
                [
                    'order_reference' => $orderReference,
                    'vendor_name' => $terms['store_name'],
                    'payment_intent_id' => $paymentIntentId,
                    'gross_cents' => (int) $grossCents,
                    'commission_bps' => $terms['commission_bps'],
                    'commission_cents' => $commission,
                    'amount_cents' => (int) $grossCents - $commission,
                ],
            );
        }
    }
}
