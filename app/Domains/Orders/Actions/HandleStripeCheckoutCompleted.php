<?php

namespace App\Domains\Orders\Actions;

use App\Domains\Orders\Mail\OrderConfirmation;
use App\Domains\Orders\Models\Order;
use App\Domains\Catalog\Models\ProductVariant;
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
        $justPaid = DB::transaction(function () use ($order) {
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

            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'stripe_payment_intent_id' => $session['payment_intent'] ?? null,
            ]);

            foreach ($order->items as $item) {
                if (! $item->product_variant_id) {
                    continue;
                }

                $variant = ProductVariant::whereKey($item->product_variant_id)->lockForUpdate()->first();

                if ($variant) {
                    $variant->decrement('quantity', min($item->quantity, $variant->quantity));
                }
            }

            return $order;
        });

        // Sent after the commit, so the queued job always sees the paid order
        if ($justPaid) {
            Mail::to($justPaid->user)->queue(new OrderConfirmation($justPaid));
        }
    }
}
