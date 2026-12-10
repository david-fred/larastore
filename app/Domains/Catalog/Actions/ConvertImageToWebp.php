<?php

namespace App\Domains\Catalog\Actions;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

// Re-encodes an uploaded photo as WebP at a fixed maximum size. Decoding and re-encoding keeps only the pixels,
// so embedded scripts, trailing data and most metadata do not survive the conversion.
class ConvertImageToWebp
{
    private const MAX_EDGE = 1600;

    private const QUALITY = 82;

    public function handle(string $path): string
    {
        if (str_ends_with(strtolower($path), '.webp')) {
            return $path;
        }

        $disk = Storage::disk('public');

        $source = @imagecreatefromstring($disk->get($path));

        if ($source === false) {
            throw ValidationException::withMessages([
                'images' => 'One of the files could not be read as a photo. Upload a JPG, PNG or WebP.',
            ]);
        }

        $width = imagesx($source);
        $height = imagesy($source);

        // Scale down only. Small images are never enlarged.
        $scale = min(1, self::MAX_EDGE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagewebp($target, null, self::QUALITY);
        $encoded = ob_get_clean();

        imagedestroy($source);
        imagedestroy($target);

        $newPath = preg_replace('/\.[^.]+$/', '', $path).'.webp';

        $disk->put($newPath, $encoded);

        if ($newPath !== $path) {
            $disk->delete($path);
        }

        return $newPath;
    }
}
