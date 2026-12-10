<?php

namespace Tests\Feature;

use App\Domains\Catalog\Actions\SyncOptionImages;
use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OptionImageStorageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function product(): Product
    {
        $department = Department::create(['name' => 'Tech', 'slug' => 'tech-'.Str::random(4), 'active' => true]);

        $category = Category::create([
            'department_id' => $department->id,
            'name' => 'Phones',
            'slug' => 'phones-'.Str::random(4),
            'active' => true,
        ]);

        return Product::create([
            'category_id' => $category->id,
            'title' => 'Phone',
            'slug' => 'phone-'.Str::random(6),
            'price_cents' => 10000,
            'quantity' => 0,
            'active' => true,
        ]);
    }

    private function pngBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();

        imagedestroy($image);

        return $bytes;
    }

    public function test_an_option_photo_is_stored_as_webp_and_tagged_to_its_option(): void
    {
        $product = $this->product();
        $type = $product->variationTypes()->create(['name' => 'Color', 'sort_order' => 0]);
        $option = $type->options()->create(['name' => 'Teal', 'sort_order' => 0]);
        Storage::disk('public')->put('products/teal.png', $this->pngBytes(400, 300));

        app(SyncOptionImages::class)->handle($option, ['products/teal.png']);

        $this->assertDatabaseHas('product_images', [
            'product_variation_option_id' => $option->id,
            'path' => 'products/teal.webp',
        ]);
        Storage::disk('public')->assertMissing('products/teal.png');
    }
}
