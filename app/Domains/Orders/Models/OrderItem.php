<?php

namespace App\Domains\Orders\Models;

use App\Domains\Orders\Models\Order;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Models\ProductVariant;

use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'product_variant_id',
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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
