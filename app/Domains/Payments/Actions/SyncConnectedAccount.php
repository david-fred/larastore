<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Contracts\ConnectGateway;
use App\Domains\Payments\Models\ConnectedAccount;

class SyncConnectedAccount
{
    // From an account.updated webhook
    public function handle(string $stripeAccountId, bool $payoutsEnabled, bool $detailsSubmitted): void
    {
        $account = ConnectedAccount::where('stripe_account_id', $stripeAccountId)->first();

        if (! $account) {
            return;
        }

        $wasEnabled = $account->payouts_enabled;

        $account->update([
            'payouts_enabled' => $payoutsEnabled,
            'details_submitted' => $detailsSubmitted,
        ]);

        // A seller who has just been enabled gets their waiting payouts
        if ($payoutsEnabled && ! $wasEnabled) {
            app(ProcessReadyPayouts::class)->handle($account->vendor_id);
        }
    }

    // From the return page: ask Stripe directly, so the screen is right even when webhooks are delayed
    public function refresh(int $vendorId): void
    {
        $account = ConnectedAccount::where('vendor_id', $vendorId)->first();

        if (! $account) {
            return;
        }

        $remote = app(ConnectGateway::class)->retrieveAccount($account->stripe_account_id);

        $this->handle($account->stripe_account_id, $remote['payouts_enabled'], $remote['details_submitted']);
    }
}
