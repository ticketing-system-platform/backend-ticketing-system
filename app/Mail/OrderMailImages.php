<?php

namespace App\Mail;

use App\Models\Event;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class OrderMailImages
{
    /**
     * Sumber harus berkas lokal milik katalog atau unggahan admin.
     * Konversi WebP menjadi JPEG untuk kompatibilitas aplikasi email.
     */
    public function poster(Event $event): ?string
    {
        $path = parse_url((string) $event->banner, PHP_URL_PATH) ?: '';
        if (preg_match('~^/images/concerts/(?:2027/)?[\w-]+\.(webp|jpe?g|png)$~iD', $path)) {
            $root = public_path('images/concerts');
            $file = public_path(ltrim($path, '/'));
        } elseif (preg_match('~^banners/[\w-]+\.(webp|jpe?g|png|gif)$~iD', $path)) {
            $root = Storage::disk('public')->path('banners');
            $file = Storage::disk('public')->path($path);
        } else {
            return null;
        }

        $base = realpath($root);
        $file = realpath($file);
        if (! $base || ! $file || ! str_starts_with($file, $base.DIRECTORY_SEPARATOR) || ! is_readable($file)) {
            return null;
        }

        try {
            $size = getimagesize($file);
            if (! $size || $size[0] * $size[1] > 12000000 || $size[1] > $size[0] * 3) {
                return null;
            }

            $source = imagecreatefromstring(file_get_contents($file));
            $photo = imagescale($source, min(1000, $size[0]), -1, IMG_BILINEAR_FIXED);
            ob_start();
            try {
                return imagejpeg($photo, null, 82) ? ob_get_contents() : null;
            } finally {
                ob_end_clean();
            }
        } catch (Throwable) {
            Log::warning('order_mail.image_unavailable', ['event' => $event->id]);

            return null;
        }
    }

    /**
     * @return array<int, string> GIF biner berdasarkan ID tiket
     */
    public function ticketImages(Order $order): array
    {
        if ($order->status !== 'paid') {
            return [];
        }

        $tickets = $order->items->flatMap->tickets;
        if ($tickets->isEmpty()) {
            return [];
        }

        try {
            $result = Process::timeout(12)
                ->input($tickets->pluck('code')->toJson(JSON_THROW_ON_ERROR))
                ->run([config('mail.node_binary'), base_path('../frontend/scripts/render-ticket-qrs.mjs')]);
            if (! $result->successful()) {
                throw new RuntimeException('Pembuat QR tidak tersedia.');
            }

            $encoded = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
            $images = [];
            foreach ($tickets->values() as $index => $ticket) {
                $gif = base64_decode($encoded[$index] ?? '', true);
                if (! $gif || ! str_starts_with($gif, 'GIF8')) {
                    throw new RuntimeException('Gambar QR tidak lengkap.');
                }
                $images[$ticket->id] = $gif;
            }

            return $images;
        } catch (Throwable) {
            // Tautan Tiket Saya dan kode untuk check-in manual tetap dapat digunakan.
            Log::warning('order_mail.qr_unavailable', ['count' => $tickets->count()]);

            return [];
        }
    }
}
