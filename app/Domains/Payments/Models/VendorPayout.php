<?php

namespace App\Domains\Payments\Models;

use Illuminate\Database\Eloquent\Model;

// What a seller is owed for one order. The amount is fixed at payment, and refunds reduce it.
class VendorPayout extends Model
{
    public const PENDING = 'pending';

    public const TRANSFERRED = 'transferred';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'order_id',
        'vendor_id',
        'order_reference',
        'vendor_name',
        'payment_intent_id',
        'gross_cents',
        'commission_bps',
        'commission_cents',
        'amount_cents',
        'reversed_cents',
        'status',
        'stripe_transfer_id',
        'failure_reason',
        'ready_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_cents' => 'integer',
            'commission_bps' => 'integer',
            'commission_cents' => 'integer',
            'amount_cents' => 'integer',
            'reversed_cents' => 'integer',
            'ready_at' => 'datetime',
        ];
    }

    // What the seller is still owed after refunds
    public function netCents(): int
    {
        return $this->amount_cents - $this->reversed_cents;
    }
}
