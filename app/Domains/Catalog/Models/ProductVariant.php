<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Inventory\Actions\GetAvailableStock;
use App\Support\Money;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductVariant extends Model
{
    // 'price' is not fillable. Writes go through price_cents, or through the price accessor below.
    protected $fillable = ['product_id', 'price_cents', 'quantity', 'sku'];

    // Forms and Filament read dollars. price_cents is what the app stores and calculates with.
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function options(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductVariationOption::class,
            'product_variant_option',
            'product_variant_id',
            'product_variation_option_id',
        );
    }

    // "Silver / 128GB", ordered by the variation type order
    public function getLabelAttribute(): string
    {
        $this->loadMissing('options.type');

        $label = $this->options
            ->sortBy(fn ($option) => $option->type->sort_order)
            ->pluck('name')
            ->implode(' / ');

        return $label !== '' ? $label : 'Default';
    }

    public function getDisplayNameAttribute(): string
    {
        $this->loadMissing('product');

        return $this->label === 'Default'
            ? $this->product->title
            : "{$this->product->title} ({$this->label})";
    }

    // The photo for this variant: one tagged to a chosen option, else a general photo
    public function getImageUrlAttribute(): ?string
    {
        $this->loadMissing(['options', 'product.images']);

        $optionIds = $this->options->pluck('id');
        $images = $this->product->images;

        $tagged = $images->first(fn ($image) => $optionIds->contains($image->product_variation_option_id));
        $general = $images->first(fn ($image) => $image->product_variation_option_id === null);

        return ($tagged ?? $general)?->url();
    }

    // What a shopper can still buy: on-hand minus unexpired reservations
    public function availableQuantity(): int
    {
        return (int) (app(GetAvailableStock::class)->handle([$this->id])[$this->id] ?? 0);
    }
}
