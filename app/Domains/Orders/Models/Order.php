<?php

namespace App\Domains\Orders\Models;

use App\Domains\Orders\Models\OrderItem;
use App\Domains\Orders\Models\Refund;
use App\Models\User;

use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    // Statuses that mean the customer paid, including orders refunded later
    public const PAID_STATUSES = ['paid', 'partially_refunded', 'refunded'];

    // 'total' is deliberately not fillable. Orders are totalled in cents, never by assigning a dollar amount.
    protected $fillable = [
        'user_id',
        'reference',
        'status',
        'total_cents',
        'stripe_session_id',
        'stripe_payment_intent_id',
        'paid_at',
        'shipped_at',
    ];

    protected $appends = ['total'];

    protected function casts(): array
    {
        return [
            'total_cents' => 'integer',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
        ];
    }

    protected function total(): Attribute
    {
        return Attribute::make(
            get: fn () => Money::toDecimal($this->total_cents),
            set: fn ($value) => ['total_cents' => Money::toCents($value)],
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    // Pending refunds count too, so two overlapping requests can't exceed the total
    public function refundedCents(): int
    {
        return (int) $this->refunds()
            ->whereIn('status', ['pending', 'succeeded'])
            ->sum('amount_cents');
    }

    public function refundableCents(): int
    {
        return $this->total_cents - $this->refundedCents();
    }

    public function canBeRefunded(): bool
    {
        return in_array($this->status, ['paid', 'partially_refunded'], true)
            && $this->stripe_payment_intent_id !== null
            && $this->refundableCents() > 0;
    }

    public function getRefundedCentsAttribute(): int
    {
        return $this->refundedCents();
    }

    public function getRefundedAmountAttribute(): string
    {
        return Money::toDecimal($this->refundedCents());
    }
}
