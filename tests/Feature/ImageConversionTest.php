<?php

namespace Tests\Feature;

use App\Domains\Catalog\Actions\ConvertImageToWebp;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImageConversionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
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

    public function test_a_large_png_becomes_a_webp_no_wider_than_the_limit(): void
    {
        Storage::disk('public')->put('products/photo.png', $this->pngBytes(3200, 1600));

        $newPath = app(ConvertImageToWebp::class)->handle('products/photo.png');

        $this->assertSame('products/photo.webp', $newPath);
        Storage::disk('public')->assertMissing('products/photo.png');

        $info = getimagesizefromstring(Storage::disk('public')->get($newPath));
        $this->assertSame(IMAGETYPE_WEBP, $info[2]);
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);
    }

    public function test_a_small_image_is_not_enlarged(): void
    {
        Storage::disk('public')->put('products/small.png', $this->pngBytes(300, 200));

        $newPath = app(ConvertImageToWebp::class)->handle('products/small.png');

        $info = getimagesizefromstring(Storage::disk('public')->get($newPath));
        $this->assertSame(300, $info[0]);
        $this->assertSame(200, $info[1]);
    }

    public function test_a_file_that_is_not_an_image_is_rejected_and_kept(): void
    {
        Storage::disk('public')->put('products/payload.png', '<?php system($_GET["cmd"]); ?>');

        $this->assertThrows(
            fn () => app(ConvertImageToWebp::class)->handle('products/payload.png'),
            ValidationException::class,
        );

        Storage::disk('public')->assertExists('products/payload.png');
    }

    public function test_a_webp_file_is_left_alone(): void
    {
        Storage::disk('public')->put('products/done.webp', 'already converted, so it is not decoded');

        $this->assertSame('products/done.webp', app(ConvertImageToWebp::class)->handle('products/done.webp'));
        Storage::disk('public')->assertExists('products/done.webp');
    }
}
