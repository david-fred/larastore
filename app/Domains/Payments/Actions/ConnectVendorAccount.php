<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Models\ConnectedAccount;

// Creates the seller's Stripe account once, then returns a link to Stripe's hosted onboarding form
class ConnectVendorAccount
{
    public function handle(int $vendorId, string $email, string $storeName, string $returnUrl, string $refreshUrl): string
    {
        $gateway = app(ConnectGateway::class);

        $account = ConnectedAccount::where('vendor_id', $vendorId)->first();

        if (! $account) {
            $account = ConnectedAccount::create([
                'vendor_id' => $vendorId,
                'stripe_account_id' => $gateway->createExpressAccount($email, $storeName, $vendorId),
                'payouts_enabled' => false,
                'details_submitted' => false,
            ]);
        }

        return $gateway->createOnboardingLink($account->stripe_account_id, $returnUrl, $refreshUrl);
    }
}
