<?php

namespace App\Console\Commands;

use App\Models\Event;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Jalankan setelah menambah atau mengganti foto di public/images/concerts.
 * Foto asli tidak diubah. Hasilnya dipakai kartu konser lewat Event::bannerThumbUrl().
 */
#[Signature('concerts:thumbnails')]
#[Description('Buat versi kecil foto konser untuk kartu')]
class GenerateConcertThumbnails extends Command
{
    private const WIDTH = 800;

    private const QUALITY = 78;

    public function handle(): int
    {
        $created = 0;

        foreach (File::glob(public_path('images/concerts/{*,2027/*}.webp'), GLOB_BRACE) as $photo) {
            $thumbnail = Event::thumbnailPath($photo);

            if (File::exists($thumbnail) && File::lastModified($thumbnail) >= File::lastModified($photo)) {
                continue;
            }

            File::ensureDirectoryExists(dirname($thumbnail));
            $image = imagecreatefromwebp($photo);

            if (! $image || ! imagewebp(imagescale($image, self::WIDTH, -1, IMG_BICUBIC_FIXED), $thumbnail, self::QUALITY)) {
                $this->error('Gagal memproses '.basename($photo));

                return self::FAILURE;
            }

            $created++;
        }

        $this->info("{$created} foto kecil dibuat.");

        return self::SUCCESS;
    }
}
