<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Fillable(['title', 'slug', 'description', 'venue', 'start_at', 'banner', 'status'])]
class Event extends Model
{
    protected function casts()
    {
        return [
            'start_at' => 'datetime',
        ];
    }

    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->where('start_at', '>', now());
    }

    /**
     * Tiket dijual selama konser tayang dan belum dimulai.
     */
    public function isOnSale(): bool
    {
        return $this->status === 'published' && $this->start_at->isFuture();
    }

    public function bannerUrl(): ?string
    {
        if (! $this->banner) {
            return null;
        }

        if (Str::startsWith($this->banner, 'http')) {
            return $this->banner;
        }

        return Storage::disk('public')->url($this->banner);
    }

    /**
     * Versi kecil untuk kartu. Hanya foto katalog yang memilikinya,
     * dibuat dengan: php artisan concerts:thumbnails
     */
    public function bannerThumbUrl(): ?string
    {
        $path = parse_url((string) $this->banner, PHP_URL_PATH) ?: '';

        if (! Str::startsWith($path, '/images/concerts/') || ! is_file(public_path(self::thumbnailPath($path)))) {
            return null;
        }

        return self::thumbnailPath($this->banner);
    }

    /**
     * .../images/concerts/jazz.webp menjadi .../images/concerts/800/jazz.webp
     */
    public static function thumbnailPath(string $photo): string
    {
        return Str::replaceFirst('images/concerts/', 'images/concerts/800/', $photo);
    }
}
