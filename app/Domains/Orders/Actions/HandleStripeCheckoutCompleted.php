<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Inventory\Actions\AdjustStock;
use App\Domains\Inventory\Actions\FulfilReservations;
use App\Domains\Inventory\Enums\StockReason;
use App\Domains\Orders\Mail\OrderConfirmation;
use App\Domains\Orders\Models\Order;
use App\Domains\Payments\Actions\CreateVendorPayouts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class HandleStripeCheckoutCompleted
{
    public function handle(array $session): void
    {
        $order = Order::where('stripe_session_id', $session['id'] ?? null)->first();

        if (! $order) {
            return; // Not one of our orders, e.g. a test event from the Stripe CLI
        }

        // Returns the order only when this call is the one that marked it paid
        $justPaid = DB::transaction(function () use ($order, $session) {
            // Webhooks can be retried, so only process an order once
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if ($order->status === 'paid') {
                return null;
            }

            // Stripe must have collected exactly what we totalled, to the cent
            if (($session['amount_total'] ?? null) !== $order->total_cents) {
                Log::critical('Stripe amount mismatch', [
                    'order' => $order->reference,
                    'expected_cents' => $order->total_cents,
                    'stripe_cents' => $session['amount_total'] ?? null,
                ]);

                return null;
            }

            $paidAfterExpiry = $order->status === 'expired';

            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'stripe_payment_intent_id' => $session['payment_intent'] ?? null,
            ]);

            foreach ($order->items as $item) {
                if (! $item->product_variant_id) {
                    continue;
                }

                // Stripe has already taken payment, so a shortfall is recorded and flagged, not refused
                app(AdjustStock::class)->handle(
                    $item->product_variant_id,
                    -$item->quantity,
                    StockReason::Sale,
                    reference: $order->reference,
                    allowNegative: true,
                );
            }

            app(FulfilReservations::class)->handle($order->id);

            if ($paidAfterExpiry) {
                // The hold had lapsed and the stock may have been sold to someone else. Someone must review it.
                Log::critical('Order paid after its reservation expired', ['order' => $order->reference]);
            }

            // Each seller is owed their share of this order, recorded in the same transaction as the payment
            $grossByVendor = $order->items
                ->whereNotNull('vendor_id')
                ->groupBy('vendor_id')
                ->map(fn ($items) => (int) $items->sum(fn ($item) => $item->price_cents * $item->quantity))
                ->all();

            app(CreateVendorPayouts::class)->handle(
                $order->id,
                $order->reference,
                $order->stripe_payment_intent_id,
                $grossByVendor,
            );

            return $order;
        });

        // Sent after the commit, so the queued job always sees the paid order
        if ($justPaid) {
            Mail::to($justPaid->user)->queue(new OrderConfirmation($justPaid));
        }
    }
}
