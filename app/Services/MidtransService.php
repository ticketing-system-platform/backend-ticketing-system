<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\Snap;

/**
 * Semua komunikasi dengan Midtrans dikumpulkan di sini,
 * supaya controller tetap ringkas dan mudah dibaca.
 */
class MidtransService
{
    public function __construct()
    {
        Config::$serverKey = config('midtrans.server_key');
        Config::$isProduction = (bool) config('midtrans.is_production');
        Config::$isSanitized = true; // bersihkan input sebelum dikirim
        Config::$is3ds = true; // aktifkan 3D Secure untuk kartu kredit
        // Kosong = Midtrans memakai Notification URL dari dashboard
        Config::$overrideNotifUrl = config('midtrans.notification_url');
    }

    /**
     * Minta Snap token untuk sebuah order.
     * Token ini dipakai React untuk membuka popup pembayaran (window.snap.pay).
     */
    public function createSnapToken(Order $order): string
    {
        $order->loadMissing('user', 'items.ticketType.event');

        $itemDetails = $order->items->map(fn (OrderItem $item) => [
            'id' => (string) $item->ticket_type_id,
            'price' => $item->price,
            'quantity' => $item->qty,
            // Midtrans membatasi nama item maksimal 50 karakter
            'name' => Str::limit($item->ticketType->event->title.' - '.$item->ticketType->name, 47),
        ])->all();

        $params = [
            'transaction_details' => [
                'order_id' => $order->order_code, // harus unik, tidak boleh dipakai ulang
                'gross_amount' => $order->total, // harus SAMA dengan jumlah price × quantity
            ],
            'item_details' => $itemDetails,
            'customer_details' => [
                'first_name' => $order->user->name,
                'email' => $order->user->email,
            ],
            // Batas waktu pembayaran, sama dengan expires_at di tabel orders
            'expiry' => [
                'start_time' => $order->created_at->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => config('midtrans.expiry_minutes'),
            ],
        ];

        return Snap::getSnapToken($params);
    }

    /**
     * Baca status transaksi langsung dari Midtrans, tanpa menunggu webhook.
     * Null berarti belum ada transaksi, misalnya pelanggan belum memilih metode bayar.
     *
     * @return array<string, mixed>|null
     *
     * @throws ConnectionException
     */
    public function fetchStatus(Order $order): ?array
    {
        $status = Http::withBasicAuth((string) config('midtrans.server_key'), '')
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(5)
            ->get(Config::getBaseUrl().'/v2/'.rawurlencode($order->order_code).'/status')
            ->json();

        // Midtrans tetap menjawab HTTP 200 untuk transaksi yang tidak ditemukan
        return is_array($status)
            && ($status['order_id'] ?? null) === $order->order_code
            && isset($status['transaction_status'], $status['gross_amount']) ? $status : null;
    }

    /**
     * Pastikan notifikasi benar-benar dari Midtrans, bukan request palsu.
     * signature_key = sha512(order_id + status_code + gross_amount + server_key)
     *
     * Catatan: gross_amount dari Midtrans berupa string, mis. "150000.00".
     * Pakai apa adanya, JANGAN diubah menjadi angka.
     */
    public function isValidSignature(array $payload): bool
    {
        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (! is_string($payload[$field] ?? null) && ! is_int($payload[$field] ?? null)) {
                return false;
            }
        }

        $keys = array_unique(array_filter([
            config('midtrans.signature_key'),
            config('midtrans.server_key'),
        ]));

        foreach ($keys as $key) {
            $expected = hash('sha512',
                $payload['order_id'].
                $payload['status_code'].
                $payload['gross_amount'].
                $key
            );

            if (hash_equals($expected, (string) $payload['signature_key'])) {
                return true;
            }
        }

        return false;
    }
}
