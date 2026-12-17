<?php

namespace App\Http\Controllers;

use App\Domains\Orders\Actions\HandleStripeCheckoutCompleted;
use App\Domains\Orders\Actions\RecordStripeRefunds;
use App\Domains\Payments\Actions\ClaimStripeEvent;
use App\Domains\Payments\Actions\SettleStripeEvent;
use App\Domains\Payments\Actions\SyncConnectedAccount;
use App\Domains\Payments\Enums\ClaimResult;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;

class StripeWebhookController extends Controller
{
    public function handle(
        Request $request,
        ClaimStripeEvent $claim,
        SettleStripeEvent $settle,
        HandleStripeCheckoutCompleted $handleCompleted,
        RecordStripeRefunds $recordRefunds,
        SyncConnectedAccount $syncAccount,
    ): Response {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                $request->header('Stripe-Signature', ''),
                config('services.stripe.webhook_secret'),
            );
        } catch (\UnexpectedValueException | SignatureVerificationException) {
            // Not from Stripe, or the payload was altered
            return response('Invalid signature', 400);
        }

        // Every event is claimed once. A repeat of a finished event is acknowledged, not run again.
        $claimed = $claim->handle($event->id, $event->type);

        if ($claimed === ClaimResult::Skip) {
            return response('Already processed', 200);
        }

        if ($claimed === ClaimResult::Busy) {
            // A 409 makes Stripe deliver the event again later
            return response('Still processing', 409);
        }

        $handler = match ($event->type) {
            'checkout.session.completed' => fn () => $handleCompleted->handle($event->data->object->toArray()),
            'charge.refunded' => fn () => $recordRefunds->handle($event->data->object->toArray()),
            'account.updated' => function () use ($event, $syncAccount) {
                $account = $event->data->object->toArray();

                $syncAccount->handle(
                    (string) ($account['id'] ?? ''),
                    (bool) ($account['payouts_enabled'] ?? false),
                    (bool) ($account['details_submitted'] ?? false),
                );
            },
            default => null,
        };

        try {
            if ($handler) {
                $handler();
            }

            $settle->handle($event->id, $handler ? 'processed' : 'ignored');
        } catch (Throwable $e) {
            report($e);
            $settle->handle($event->id, 'failed', $e->getMessage());

            // A 500 makes Stripe retry the event later
            return response('Processing failed', 500);
        }

        return response('OK', 200);
    }
}
