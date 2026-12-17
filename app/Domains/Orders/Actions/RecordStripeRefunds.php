<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Orders\Models\Order;
use App\Domains\Payments\Actions\ReverseVendorPayouts;
use Illuminate\Support\Facades\DB;

// Brings refunds made in the Stripe dashboard into our records.
// Refunds we started ourselves are already recorded, so they are claimed, never duplicated.
class RecordStripeRefunds
{
    public function handle(array $charge): void
    {
        $paymentIntent = $charge['payment_intent'] ?? null;

        if (! $paymentIntent) {
            return;
        }

        $orderId = Order::where('stripe_payment_intent_id', $paymentIntent)->value('id');

        if (! $orderId) {
            return; // Not one of our orders
        }

        DB::transaction(function () use ($orderId, $charge) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            $recorded = false;

            foreach ($charge['refunds']['data'] ?? [] as $stripeRefund) {
                if (($stripeRefund['status'] ?? null) !== 'succeeded') {
                    continue;
                }

                if ($order->refunds()->where('stripe_refund_id', $stripeRefund['id'])->exists()) {
                    continue;
                }

                // A refund we started may still be waiting for Stripe's reply. Claim that row.
                $waiting = $order->refunds()
                    ->where('status', 'pending')
                    ->whereNull('stripe_refund_id')
                    ->where('amount_cents', $stripeRefund['amount'])
                    ->lockForUpdate()
                    ->first();

                if ($waiting) {
                    $waiting->update([
                        'status' => 'succeeded',
                        'stripe_refund_id' => $stripeRefund['id'],
                    ]);
                } else {
                    $order->refunds()->create([
                        'amount_cents' => $stripeRefund['amount'],
                        'reason' => 'Refunded in the Stripe dashboard',
                        'status' => 'succeeded',
                        'stripe_refund_id' => $stripeRefund['id'],
                        'created_by' => null,
                    ]);
                }

                $recorded = true;
            }

            if ($recorded) {
                // Restocking is never automatic for dashboard refunds. That decision stays with an admin.
                $order->update([
                    'status' => $order->refundableCents() <= 0 ? 'refunded' : 'partially_refunded',
                ]);
            }
        });

        $order = Order::find($orderId);

        app(ReverseVendorPayouts::class)->handle($order->id, $order->total_cents, $order->refundedCents());
    }
}
