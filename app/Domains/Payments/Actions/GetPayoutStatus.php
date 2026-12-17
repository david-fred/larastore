<?php

namespace App\Domains\Payments\Actions;

use App\Domains\Payments\Models\ConnectedAccount;

class GetPayoutStatus
{
    public function handle(int $vendorId): array
    {
        $account = ConnectedAccount::where('vendor_id', $vendorId)->first();

        return [
            'started' => $account !== null,
            'enabled' => (bool) $account?->payouts_enabled,
        ];
    }
}
