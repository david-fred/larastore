<?php

namespace App\Domains\Orders\Models;

use App\Domains\Orders\Models\Order;

use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    protected $fillable = [
        'order_id',
        'amount_cents',
        'reason',
        'status',
        'stripe_refund_id',
        'created_by',
    ];

    protected $appends = ['amount'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
        ];
    }

    protected function amount(): Attribute
    {
        return Attribute::make(
            get: fn () => Money::toDecimal($this->amount_cents),
            set: fn ($value) => ['amount_cents' => Money::toCents($value)],
        );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
