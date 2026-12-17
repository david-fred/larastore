<?php

namespace App\Domains\Vendors\Actions;

use App\Domains\Vendors\Models\Vendor;

// What other domains need to know about a seller. Plain values only, never the Vendor model.
class GetVendorTerms
{
    public function handle(int $vendorId): array
    {
        $vendor = Vendor::whereKey($vendorId)->firstOrFail();

        return [
            'store_name' => $vendor->store_name,
            // Commission is stored as a percentage (10.00) and used as basis points (1000) for exact integer maths
            'commission_bps' => (int) round((float) $vendor->commission_rate * 100),
        ];
    }
}
