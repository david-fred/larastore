<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Actions\GenerateProductVariants;
use App\Domains\Catalog\Actions\SyncProductImages;
use App\Domains\Catalog\Actions\SyncProductVariationTypes;

use App\Domains\Catalog\Models\Product;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StoreProduct
{
    public function handle(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $gallery = Arr::pull($data, 'gallery', []);
            $variationTypes = Arr::pull($data, 'variation_types', []);

            $data['slug'] = $data['slug'] ?? Str::slug($data['title']);

            $product = Product::create($data);

            // Types first, so option photos can attach. Variants last, so they see every option.
            app(SyncProductVariationTypes::class)->handle($product, $variationTypes);
            app(SyncProductImages::class)->handle($product, $gallery);
            app(GenerateProductVariants::class)->handle($product);

            return $product;
        });
    }
}
