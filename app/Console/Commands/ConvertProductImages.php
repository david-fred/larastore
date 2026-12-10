<?php

namespace App\Console\Commands;

use App\Domains\Catalog\Actions\ConvertImageToWebp;
use App\Domains\Catalog\Models\ProductImage;
use Illuminate\Console\Command;

class ConvertProductImages extends Command
{
    protected $signature = 'images:to-webp';

    protected $description = 'Re-encode existing product photos as WebP at a fixed maximum size';

    public function handle(ConvertImageToWebp $convert): int
    {
        $converted = 0;

        ProductImage::where('path', 'not like', '%.webp')
            ->chunkById(100, function ($images) use ($convert, &$converted) {
                foreach ($images as $image) {
                    try {
                        $image->update(['path' => $convert->handle($image->path)]);
                        $converted++;
                    } catch (\Throwable $e) {
                        $this->warn("Skipped image #{$image->id} ({$image->path}): {$e->getMessage()}");
                    }
                }
            });

        $this->info("Converted {$converted} image(s).");

        return self::SUCCESS;
    }
}
