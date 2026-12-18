<?php

namespace App\Domains\Payments\Gateways;

use App\Domains\Payments\Contracts\ConnectGateway;
use RuntimeException;
use Stripe\StripeClient;

// The only class that talks to Stripe about connected accounts and transfers
class StripeConnectGateway implements ConnectGateway
{
    // Country for seller accounts. Change it when you onboard sellers elsewhere, after checking Stripe's country list.
    private const COUNTRY = 'US';

    private function client(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    public function createExpressAccount(string $email, string $storeName, int $vendorId): string
    {
        // Stripe prints a deprecation notice for Accounts v1. It is not an error, so it is ignored here.
        // Accounts v2 is the long-term path, and this call is the only one that needs changing when we move.
        $account = $this->withoutStripeNotice(fn () => $this->client()->accounts->create([
            'type' => 'express',
            'country' => self::COUNTRY,
            'email' => $email,
            'capabilities' => ['transfers' => ['requested' => true]],
            'business_profile' => ['name' => $storeName],
            'metadata' => ['vendor_id' => (string) $vendorId],
        ], ['idempotency_key' => "vendor-account-{$vendorId}"]));

        return $account->id;
    }

    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        return $this->client()->accountLinks->create([
            'account' => $accountId,
            'type' => 'account_onboarding',
            'return_url' => $returnUrl,
            'refresh_url' => $refreshUrl,
        ])->url;
    }

    public function retrieveAccount(string $accountId): array
    {
        $account = $this->client()->accounts->retrieve($accountId);

        return [
            'id' => $account->id,
            'payouts_enabled' => (bool) $account->payouts_enabled,
            'details_submitted' => (bool) $account->details_submitted,
        ];
    }

    public function latestChargeFor(string $paymentIntentId): string
    {
        $intent = $this->client()->paymentIntents->retrieve($paymentIntentId);

        if (! $intent->latest_charge) {
            throw new RuntimeException("Payment {$paymentIntentId} has no charge yet.");
        }

        return is_string($intent->latest_charge) ? $intent->latest_charge : $intent->latest_charge->id;
    }

    public function createTransfer(
        string $accountId,
        int $amountCents,
        string $chargeId,
        string $idempotencyKey,
        array $metadata,
    ): string {
        // Linking the transfer to the charge lets Stripe fund it before the payment settles into balance
        $transfer = $this->client()->transfers->create([
            'amount' => $amountCents,
            'currency' => 'usd',
            'destination' => $accountId,
            'source_transaction' => $chargeId,
            'metadata' => $metadata,
        ], ['idempotency_key' => $idempotencyKey]);

        return $transfer->id;
    }

    public function createReversal(string $transferId, int $amountCents, string $idempotencyKey): void
    {
        $this->client()->transfers->createReversal(
            $transferId,
            ['amount' => $amountCents],
            ['idempotency_key' => $idempotencyKey],
        );
    }

    // Runs one Stripe call with its own deprecation notices muted. Every other warning still surfaces.
    private function withoutStripeNotice(callable $call): mixed
    {
        set_error_handler(function (int $severity, string $message) {
            return str_contains($message, 'Accounts v2');
        }, E_USER_WARNING | E_USER_DEPRECATED);

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }
}
