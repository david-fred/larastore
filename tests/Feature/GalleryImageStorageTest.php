<?php

namespace Tests\Feature;

use App\Domains\Catalog\Actions\SyncProductImages;
use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GalleryImageStorageTest extends TestCase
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

    public function test_a_new_gallery_photo_is_stored_as_webp(): void
    {
        $product = $this->product();
        Storage::disk('public')->put('products/new.png', $this->pngBytes(400, 300));

        app(SyncProductImages::class)->handle($product, [['path' => 'products/new.png']]);

        $this->assertDatabaseHas('product_images', [
            'product_id' => $product->id,
            'path' => 'products/new.webp',
        ]);
        Storage::disk('public')->assertMissing('products/new.png');
    }
}
