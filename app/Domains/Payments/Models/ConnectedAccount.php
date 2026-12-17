<?php

namespace App\Domains\Payments\Models;

use Illuminate\Database\Eloquent\Model;

// A seller's Stripe account. We store only Stripe's ID and two flags, never bank or identity details.
class ConnectedAccount extends Model
{
    protected $fillable = [
        'vendor_id',
        'stripe_account_id',
        'payouts_enabled',
        'details_submitted',
    ];

    protected function casts(): array
    {
        return [
            'payouts_enabled' => 'boolean',
            'details_submitted' => 'boolean',
        ];
    }
}
