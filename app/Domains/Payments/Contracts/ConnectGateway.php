<?php

namespace App\Domains\Payments\Contracts;

// Everything the payouts need from Stripe. The rest of the app depends on this interface, not on Stripe.
interface ConnectGateway
{
    public function createExpressAccount(string $email, string $storeName, int $vendorId): string;

    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string;

    // Returns ['id' => ..., 'payouts_enabled' => bool, 'details_submitted' => bool]
    public function retrieveAccount(string $accountId): array;

    public function latestChargeFor(string $paymentIntentId): string;

    public function createTransfer(
        string $accountId,
        int $amountCents,
        string $chargeId,
        string $idempotencyKey,
        array $metadata,
    ): string;

    public function createReversal(string $transferId, int $amountCents, string $idempotencyKey): void;
}
