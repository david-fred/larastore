<?php

namespace Tests\Feature;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Department;
use App\Domains\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConvertExistingImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_existing_photos_are_converted_and_their_rows_updated(): void
    {
        $department = Department::create(['name' => 'Tech', 'slug' => 'tech-'.Str::random(4), 'active' => true]);

        $category = Category::create([
            'department_id' => $department->id,
            'name' => 'Phones',
            'slug' => 'phones-'.Str::random(4),
            'active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'title' => 'Phone',
            'slug' => 'phone-'.Str::random(6),
            'price_cents' => 10000,
            'quantity' => 0,
            'active' => true,
        ]);

        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagepng($image);
        Storage::disk('public')->put('products/legacy.png', ob_get_clean());
        imagedestroy($image);

        $product->images()->create(['path' => 'products/legacy.png', 'sort_order' => 0]);

        $this->artisan('images:to-webp')->assertSuccessful();

        $this->assertDatabaseHas('product_images', ['path' => 'products/legacy.webp']);
        Storage::disk('public')->assertMissing('products/legacy.png');
    }
}
