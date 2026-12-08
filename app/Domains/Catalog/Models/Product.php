<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\ProductImage;
use App\Domains\Catalog\Models\ProductVariant;
use App\Domains\Catalog\Models\ProductVariationType;
use App\Domains\Vendors\Models\Vendor;

use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[\Illuminate\Database\Eloquent\Attributes\UsePolicy(\App\Domains\Catalog\Policies\ProductPolicy::class)]
class Product extends Model
{
    protected $fillable = [
        'category_id',
        'title',
        'slug',
        'description',
        'price',
        'price_cents',
        'quantity',
        'active',
        'vendor_id',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    // Forms and Filament read dollars. price_cents is what the app stores and calculates with.
    protected $appends = ['price'];

    protected function price(): Attribute
    {
        return Attribute::make(
            get: fn () => Money::toDecimal($this->price_cents),
            set: fn ($value) => ['price_cents' => Money::toCents($value)],
        );
    }

    public function getTotalStockAttribute(): int
    {
        return $this->variants->isNotEmpty()
            ? (int) $this->variants->sum('quantity')
            : (int) $this->quantity;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function variationTypes(): HasMany
    {
        return $this->hasMany(ProductVariationType::class)->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
