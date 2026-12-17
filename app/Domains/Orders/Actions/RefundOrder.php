<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Inventory\Actions\AdjustStock;
use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Orders\Models\Order;
use App\Domains\Orders\Models\Refund;
use App\Domains\Payments\Actions\ReverseVendorPayouts;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

class RefundOrder
{
    public function handle(Order $order, int $amountCents, string $reason, User $admin, bool $restock = false): Refund
    {
        // Step 1: reserve the amount in the database
        $refund = DB::transaction(function () use ($order, $amountCents, $reason, $admin) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $order->canBeRefunded()) {
                throw ValidationException::withMessages([
                    'amount' => 'This order cannot be refunded.',
                ]);
            }

            if ($amountCents <= 0 || $amountCents > $order->refundableCents()) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund must be more than $0 and no more than '.Money::format($order->refundableCents()).'.',
                ]);
            }

            return $order->refunds()->create([
                'amount_cents' => $amountCents,
                'reason' => $reason,
                'status' => 'pending',
                'created_by' => $admin->id,
            ]);
        });

        // Step 2: call Stripe outside the transaction, so no row lock is held during the network call
        try {
            $stripeRefund = (new StripeClient(config('services.stripe.secret')))->refunds->create(
                [
                    'payment_intent' => $order->stripe_payment_intent_id,
                    'amount' => $refund->amount_cents,
                    'reason' => 'requested_by_customer',
                    'metadata' => [
                        'order_reference' => $order->reference,
                        'refund_id' => $refund->id,
                    ],
                ],
                ['idempotency_key' => 'refund-'.$refund->id],
            );
        } catch (ApiErrorException $e) {
            Log::error('Stripe refund failed', ['refund_id' => $refund->id, 'message' => $e->getMessage()]);

            // A failed refund stops counting toward the refunded total, which releases the amount
            $refund->update(['status' => 'failed']);

            throw ValidationException::withMessages([
                'amount' => 'Stripe rejected the refund. Check the logs for details.',
            ]);
        }

        // Step 3: record the result, set the order status, and restock if asked
        DB::transaction(function () use ($order, $refund, $stripeRefund, $restock, $admin) {
            $refund->update([
                'status' => 'succeeded',
                'stripe_refund_id' => $stripeRefund->id,
            ]);

            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            $order->update([
                'status' => $order->refundableCents() <= 0 ? 'refunded' : 'partially_refunded',
            ]);

            // Items return to stock only for a full refund, and only when the admin chose it
            if ($restock && $order->status === 'refunded') {
                foreach ($order->items as $item) {
                    if (! $item->product_variant_id) {
                        continue;
                    }

                    app(AdjustStock::class)->handle(
                        $item->product_variant_id,
                        $item->quantity,
                        StockReason::Refund,
                        reference: $order->reference,
                        note: "Refund #{$refund->id}",
                        user: $admin,
                    );
                }
            }
        });

        // Sellers' shares are taken back in step with the refund. A failure there never undoes the refund itself.
        app(ReverseVendorPayouts::class)->handle($order->id, $order->total_cents, $order->refundedCents());

        return $refund->fresh();
    }
}
