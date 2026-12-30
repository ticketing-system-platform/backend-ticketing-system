<?php

namespace App\Services;

use App\Mail\OrderExpiredMail;
use App\Mail\PaymentSuccessMail;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Logika bisnis order: checkout, menerima notifikasi pembayaran,
 * menerbitkan tiket, dan membatalkan order.
 */
class OrderService
{
    /**
     * Order pending menahan kuota, jadi satu akun tidak boleh menumpuknya.
     */
    private const MAX_PENDING_ORDERS = 3;

    public function __construct(private MidtransService $midtrans) {}

    /**
     * Buat order baru + tahan kuota tiket, lalu minta Snap token ke Midtrans.
     *
     * @param  array<int, array{ticket_type_id: int, qty: int}>  $items
     */
    public function checkout(User $user, array $items): Order
    {
        $order = DB::transaction(function () use ($user, $items) {
            // Kunci akun supaya checkout bersamaan tidak melewati batas order pending
            User::whereKey($user->id)->lockForUpdate()->first();

            $maxPending = $user->isDemo() ? config('demo.max_pending_orders') : self::MAX_PENDING_ORDERS;

            if ($user->orders()->where('status', 'pending')->count() >= $maxPending) {
                throw ValidationException::withMessages([
                    'items' => 'Anda masih memiliki '.$maxPending.' pesanan yang menunggu pembayaran. '
                        .'Selesaikan pembayarannya atau tunggu hingga kedaluwarsa.',
                ]);
            }

            $total = 0;
            $lines = [];

            // Urutkan berdasarkan id supaya semua request mengunci baris
            // dengan urutan yang sama (menghindari deadlock)
            foreach (collect($items)->sortBy('ticket_type_id') as $item) {
                // lockForUpdate(): baris ticket_type dikunci sampai transaksi selesai.
                // Request lain yang membeli jenis tiket yang sama harus MENUNGGU,
                // sehingga tiket tidak terjual melebihi kuota (overselling).
                $ticketType = TicketType::with('event')
                    ->lockForUpdate()
                    ->findOrFail($item['ticket_type_id']);

                if ($ticketType->event->status !== 'published') {
                    throw ValidationException::withMessages([
                        'items' => "Tiket {$ticketType->name} belum dijual.",
                    ]);
                }

                if (! $ticketType->event->isOnSale()) {
                    throw ValidationException::withMessages([
                        'items' => "Penjualan tiket {$ticketType->event->title} sudah ditutup.",
                    ]);
                }

                if ($ticketType->remaining() < $item['qty']) {
                    throw ValidationException::withMessages([
                        'items' => "Sisa kuota tiket {$ticketType->name} tinggal {$ticketType->remaining()}.",
                    ]);
                }

                // Kuota langsung "ditahan" untuk order ini
                $ticketType->increment('sold', $item['qty']);

                $lines[] = [
                    'ticket_type_id' => $ticketType->id,
                    'qty' => $item['qty'],
                    'price' => $ticketType->price, // harga disalin saat checkout
                ];
                $total += $ticketType->price * $item['qty'];
            }

            $order = $user->orders()->create([
                'order_code' => $this->generateOrderCode(),
                'total' => $total,
                'status' => 'pending',
                'expires_at' => now()->addMinutes(config('midtrans.expiry_minutes')),
            ]);
            $order->items()->createMany($lines);

            return $order;
        });

        // Snap token diminta DI LUAR transaksi supaya lock database
        // tidak tertahan selama menunggu respons HTTP dari Midtrans.
        try {
            $order->update(['snap_token' => $this->midtrans->createSnapToken($order)]);
        } catch (Throwable $e) {
            report($e); // catat ke storage/logs/laravel.log
            $this->cancel($order, 'failed', sendEmail: false);
            abort(502, 'Gagal terhubung ke Midtrans. Silakan coba lagi.');
        }

        return $order;
    }

    /**
     * Cocokkan order pending dengan status di Midtrans, untuk webhook yang terlambat atau
     * tidak pernah sampai. Gangguan di sini tidak boleh menggagalkan halaman yang memanggilnya.
     */
    public function syncWithMidtrans(Order $order): void
    {
        if ($order->status !== 'pending') {
            return;
        }

        rescue(function () use ($order) {
            // Halaman status bertanya setiap 5 detik, dan bisa terbuka di beberapa tab
            $throttle = 'midtrans-status:'.$order->id;
            if (! Cache::add($throttle, true, 4)) {
                return;
            }

            try {
                $status = $this->midtrans->fetchStatus($order);
            } catch (ConnectionException) {
                // Jangan membuat setiap permintaan ikut menunggu selama Midtrans tidak bisa dihubungi
                Cache::put($throttle, true, 30);

                return;
            }

            // Status lain (pending, deny) tidak mengubah order, jadi tidak perlu dicatat berulang kali
            $final = match ($status['transaction_status'] ?? null) {
                'settlement', 'expire' => true,
                'capture' => ($status['fraud_status'] ?? 'accept') === 'accept',
                default => false,
            };

            if ($final) {
                $this->handleNotification(Arr::only($status, [
                    'order_id', 'gross_amount', 'status_code', 'transaction_status',
                    'transaction_id', 'payment_type', 'fraud_status', 'currency',
                ]));
                $order->refresh();
            }
        });
    }

    /**
     * Proses notifikasi (webhook) dari Midtrans, atau status yang dibaca syncWithMidtrans().
     * Signature webhook sudah diverifikasi di controller sebelum method ini dipanggil.
     */
    public function handleNotification(array $payload): void
    {
        DB::transaction(function () use ($payload) {
            // Kunci baris order: jika Midtrans mengirim notifikasi yang sama
            // dua kali bersamaan, keduanya diproses bergantian (tidak dobel).
            $order = Order::where('order_code', $payload['order_id'])->lockForUpdate()->first();

            if (! $order) {
                Log::warning('Notifikasi Midtrans untuk order yang tidak dikenal.', [
                    'order_id' => $payload['order_id'],
                ]);

                return;
            }

            $total = (string) $order->total;
            if (! in_array((string) $payload['gross_amount'], [$total, $total.'.0', $total.'.00'], true)) {
                throw ValidationException::withMessages([
                    'gross_amount' => 'Nominal pembayaran tidak sesuai dengan total pesanan.',
                ]);
            }

            $status = $payload['transaction_status'];
            $received = $status === 'settlement'
                || ($status === 'capture' && ($payload['fraud_status'] ?? 'accept') === 'accept');
            $reversed = $this->isReversal($order, $payload);
            $partial = in_array($status, ['partial_refund', 'partial_chargeback'], true);

            // IDEMPOTEN: order yang sudah lunas hanya bisa berubah karena uangnya dikembalikan,
            // jadi walaupun webhook datang berkali-kali, tiket & email tidak dobel.
            if ($order->status === 'refunded' || ($order->status === 'paid' && ! $reversed && ! $partial)) {
                return;
            }

            // Simpan hanya bidang notifikasi yang sudah divalidasi.
            $order->payments()->create([
                'transaction_id' => $payload['transaction_id'] ?? null,
                'payment_type' => $payload['payment_type'] ?? null,
                'transaction_status' => $status,
                'raw_response' => $payload,
            ]);

            if ($reversed) {
                $this->refund($order);
            } elseif ($partial) {
                Log::warning('Pengembalian dana sebagian. Tiket tetap berlaku, periksa pesanan ini.', [
                    'order_id' => $order->order_code,
                ]);
            } elseif ($received) {
                $this->acceptPayment($order);
            } elseif ($order->status !== 'pending') {
                // Order yang sudah ditutup tidak dibatalkan lagi (mencegah kuota kembali dua kali)
                return;
            } elseif ($status === 'expire') {
                $this->cancel($order, 'expired');
            } elseif ($status === 'cancel') {
                $this->cancel($order, 'failed');
            }
            // Status lain cukup dicatat di tabel payments. Termasuk "deny": hanya satu percobaan
            // yang ditolak, dan pelanggan masih bisa membayar order yang sama sampai batas waktunya.
        });
    }

    /**
     * Seluruh uang dikembalikan: refund, chargeback, atau pembatalan kartu yang sudah
     * diterima. Pembatalan percobaan bayar lain pada order yang sama tidak termasuk.
     */
    private function isReversal(Order $order, array $payload): bool
    {
        if ($payload['transaction_status'] === 'cancel') {
            return isset($payload['transaction_id'])
                && $order->payments()->received()->where('transaction_id', $payload['transaction_id'])->exists();
        }

        return in_array($payload['transaction_status'], ['refund', 'chargeback'], true);
    }

    /**
     * Terbitkan tiket untuk pembayaran yang diterima. Jika order terlanjur ditutup, ambil
     * kembali kuotanya. Bila sudah tidak tersedia, admin harus mengembalikan uangnya.
     */
    private function acceptPayment(Order $order): void
    {
        if ($order->status === 'pending' || $this->reclaimQuota($order)) {
            $this->markAsPaid($order);

            return;
        }

        Log::critical('Pembayaran diterima, tetapi tiket sudah tidak tersedia. Lakukan refund di Midtrans.', [
            'order_id' => $order->order_code,
        ]);
    }

    private function reclaimQuota(Order $order): bool
    {
        // Urutan kunci sama dengan checkout untuk menghindari deadlock
        $ticketTypes = TicketType::with('event')
            ->whereKey($order->items->pluck('ticket_type_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($order->items as $item) {
            $ticketType = $ticketTypes[$item->ticket_type_id];

            if (! $ticketType->event->isOnSale() || $ticketType->remaining() < $item->qty) {
                return false;
            }
        }

        foreach ($order->items as $item) {
            $ticketTypes[$item->ticket_type_id]->increment('sold', $item->qty);
        }

        return true;
    }

    /**
     * Tandai order sudah direfund. Tiketnya otomatis tidak berlaku karena
     * check-in dan Tiket Saya hanya menerima order berstatus "paid".
     */
    private function refund(Order $order): void
    {
        // Kuota order expired/failed sudah dikembalikan saat order ditutup
        $holdsQuota = in_array($order->status, ['pending', 'paid'], true);

        $order->update(['status' => 'refunded']);

        if ($holdsQuota) {
            $order->releaseQuota();
        }
    }

    /**
     * Tandai order lunas, terbitkan tiket (1 tiket per orang), lalu kirim email.
     */
    public function markAsPaid(Order $order): void
    {
        $order->update(['status' => 'paid', 'paid_at' => now()]);

        foreach ($order->items as $item) {
            for ($i = 0; $i < $item->qty; $i++) {
                $item->tickets()->create(['code' => $this->generateTicketCode()]);
            }
        }

        // Masuk antrean (queue) dan baru dikirim SETELAH transaksi commit
        // (lihat afterCommit() di PaymentSuccessMail)
        Mail::to($order->user)->queue(new PaymentSuccessMail($order));
    }

    /**
     * Batalkan order (expired / failed) dan kembalikan kuota tiket.
     */
    public function cancel(Order $order, string $status, bool $sendEmail = true): void
    {
        DB::transaction(function () use ($order, $status, $sendEmail) {
            $order->update(['status' => $status]);
            $order->releaseQuota();

            if ($sendEmail) {
                Mail::to($order->user)->queue(new OrderExpiredMail($order));
            }
        });
    }

    /**
     * Cadangan jika webhook "expire" tidak pernah datang, misalnya customer
     * menutup popup Snap tanpa memilih metode pembayaran (Midtrans tidak
     * mencatat transaksi apa pun, sehingga tidak akan mengirim notifikasi).
     * Dipanggil oleh scheduler lewat command orders:expire.
     */
    public function expireOverdueOrders(): int
    {
        // Beri jeda 5 menit setelah expires_at agar notifikasi Midtrans
        // yang terlambat masih sempat diproses lebih dulu.
        $orderIds = Order::where('status', 'pending')
            ->where('expires_at', '<', now()->subMinutes(5))
            ->pluck('id');

        $count = 0;

        foreach ($orderIds as $id) {
            // Jangan menutup order yang sudah dibayar tetapi webhook-nya tidak sampai
            $this->syncWithMidtrans(Order::find($id));

            DB::transaction(function () use ($id, &$count) {
                $order = Order::lockForUpdate()->find($id);

                // Cek ulang: bisa saja webhook sudah mengubah statusnya
                if ($order->status === 'pending') {
                    $this->cancel($order, 'expired');
                    $count++;
                }
            });
        }

        return $count;
    }

    /**
     * Hapus pesanan percobaan akun demo yang berumur lebih dari sehari, lalu kembalikan kuotanya.
     * Beberapa pesanan lunas terbaru disimpan supaya dashboard dan Tiket Saya tidak kosong.
     * Dipanggil oleh scheduler lewat command demo:cleanup.
     */
    public function deleteOldDemoOrders(): int
    {
        $orders = Order::whereHas('user', fn ($user) => $user->whereIn('email', config('demo.accounts')));

        $keptIds = $orders->clone()
            ->where('status', 'paid')
            ->latest()
            ->latest('id')
            ->take(config('demo.kept_orders'))
            ->pluck('id');

        // Order pending ditutup lebih dulu oleh orders:expire
        $orderIds = $orders->clone()
            ->where('status', '!=', 'pending')
            ->where('created_at', '<', now()->subDay())
            ->whereKeyNot($keptIds)
            ->pluck('id');

        foreach ($orderIds as $id) {
            DB::transaction(function () use ($id) {
                $order = Order::lockForUpdate()->find($id);

                foreach ($order?->items ?? [] as $item) {
                    // Order yang ditutup sudah mengembalikan kuotanya, kecuali kursi yang telanjur check-in
                    $seats = $order->status === 'paid'
                        ? $item->qty
                        : $item->tickets()->whereNotNull('checked_in_at')->count();

                    TicketType::whereKey($item->ticket_type_id)->decrement('sold', $seats);
                }

                // Item, tiket, dan catatan pembayarannya ikut terhapus (cascade)
                $order?->delete();
            });
        }

        return $orderIds->count();
    }

    private function generateOrderCode(): string
    {
        // Contoh: INV-20261014-K7Q2XM
        return 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
    }

    private function generateTicketCode(): string
    {
        // Contoh: TKT-9F2KD81QZA (inilah isi QR code)
        do {
            $code = 'TKT-'.Str::upper(Str::random(10));
        } while (Ticket::where('code', $code)->exists());

        return $code;
    }
}
