<?php

namespace App\Domains\Orders\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// An order item is a snapshot. It stores copied fields and IDs, and never loads live Catalog data.
class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'product_variant_id',
        'vendor_id',
        'title',
        'variant_label',
        'price_cents',
        'quantity',
    ];

    protected $appends = ['price'];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'quantity' => 'integer',
        ];
    }

    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn () => Money::toDecimal($this->price_cents),
            set: fn ($value) => ['price_cents' => Money::toCents($value)],
        );
    }

    // "iphone 16 (Black / 128GB)", for emails and receipts. Collapses stray spaces from the title.
    public function getDisplayNameAttribute(): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $this->title));

        return $this->variant_label && $this->variant_label !== 'Default'
            ? "{$name} ({$this->variant_label})"
            : $name;
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
