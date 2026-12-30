<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Pesanan contoh supaya dashboard situs demo tidak kosong. Pelanggannya rekaan dan tidak bisa login.
 * Data ditulis langsung ke database, jadi tidak ada email atau permintaan ke Midtrans.
 */
class SampleOrderService
{
    private const CUSTOMERS = [
        'Ayu Lestari', 'Bagas Pratama', 'Citra Maharani', 'Dimas Saputra', 'Eka Wulandari', 'Fajar Nugroho',
        'Gita Permata', 'Hendra Wijaya', 'Indah Puspita', 'Joko Santoso', 'Kartika Dewi', 'Lukman Hakim',
        'Maya Anggraini', 'Nanda Kurniawan', 'Olivia Hartono', 'Putri Rahmawati', 'Rizky Ramadhan', 'Sari Utami',
        'Taufik Hidayat', 'Umi Kalsum', 'Vina Oktaviani', 'Wahyu Setiawan', 'Yoga Firmansyah', 'Zahra Aulia',
        'Agus Salim', 'Bella Safitri', 'Candra Gunawan', 'Dewi Kusuma', 'Edo Prasetyo', 'Fitri Handayani',
        'Galih Purnomo', 'Hana Pertiwi', 'Irfan Maulana', 'Jihan Amalia', 'Kevin Tanuwijaya', 'Laras Ayuningtyas',
        'Mira Susanti', 'Nando Siregar', 'Rani Melati', 'Surya Darmawan',
    ];

    /** Bagian kuota yang terjual, mulai dari konser terdekat. Konser setelahnya belum terjual. */
    private const UPCOMING_SHARES = [0.6, 0.45, 0.3, 0.3, 0.2, 0.2, 0.2, 0.1, 0.1, 0.1];

    private const PAST_SHARE = 0.85;

    private const MAX_SEATS_PER_EVENT = 120;

    /** Penjualan dimulai sekian hari sebelum hari ini, atau sebelum acaranya */
    private const SALES_DAYS = 45;

    private Randomizer $random;

    /**
     * Ganti seluruh pesanan contoh dengan yang baru, supaya tanggalnya selalu dekat dengan hari ini.
     */
    public function rebuild(): int
    {
        // Benih tetap: hasilnya serupa setiap kali dibuat ulang
        $this->random = new Randomizer(new Mt19937(2027));

        return DB::transaction(function (): int {
            // Kunci dulu dengan urutan yang sama seperti checkout, baru kuotanya dihitung
            TicketType::orderBy('id')->lockForUpdate()->get(['id']);
            $this->deleteOrders();

            $customerIds = $this->customerIds();
            $count = 0;

            foreach ($this->seatTargets() as [$event, $seats]) {
                $count += $this->fillEvent($event, $seats, $customerIds);
            }

            return $count;
        });
    }

    public function remove(): int
    {
        return DB::transaction(function (): int {
            TicketType::orderBy('id')->lockForUpdate()->get(['id']);
            $count = $this->deleteOrders();
            $this->customers()->delete();

            return $count;
        });
    }

    public function exists(): bool
    {
        return $this->orders()->exists();
    }

    private function customers(): Builder
    {
        return User::whereIn('email', array_map($this->email(...), self::CUSTOMERS));
    }

    private function orders(): Builder
    {
        return Order::whereIn('user_id', $this->customers()->select('id'));
    }

    private function email(string $name): string
    {
        return Str::slug($name, '.').'@pelanggan.test';
    }

    /**
     * @return list<int>
     */
    private function customerIds(): array
    {
        $password = Hash::make(Str::random(40)); // tidak pernah ditampilkan, jadi akunnya tidak bisa dipakai

        return array_map(fn (string $name) => User::firstOrCreate(['email' => $this->email($name)], [
            'name' => $name,
            'password' => $password,
            'role' => 'customer',
        ])->id, self::CUSTOMERS);
    }

    private function deleteOrders(): int
    {
        // Hanya order lunas yang masih memegang kuota
        $seats = OrderItem::whereIn('order_id', $this->orders()->where('status', 'paid')->select('id'))
            ->groupBy('ticket_type_id')
            ->selectRaw('ticket_type_id, sum(qty) as seats')
            ->pluck('seats', 'ticket_type_id');

        foreach ($seats as $ticketTypeId => $sold) {
            TicketType::whereKey($ticketTypeId)->decrement('sold', (int) $sold);
        }

        // Item, tiket, dan catatan pembayarannya ikut terhapus (cascade)
        return $this->orders()->delete();
    }

    /**
     * @return Collection<int, array{Event, int}>
     */
    private function seatTargets(): Collection
    {
        $target = fn (Event $event, float $share) => [
            $event,
            min(self::MAX_SEATS_PER_EVENT, (int) floor($event->ticketTypes->sum('quota') * $share)),
        ];

        $past = Event::with('ticketTypes')->where('start_at', '<', now())->orderBy('start_at')->get()
            ->map(fn (Event $event) => $target($event, self::PAST_SHARE));

        $upcoming = Event::with('ticketTypes')->published()->upcoming()->orderBy('start_at')
            ->take(count(self::UPCOMING_SHARES))->get()
            ->map(fn (Event $event, int $position) => $target($event, self::UPCOMING_SHARES[$position]));

        return $past->concat($upcoming);
    }

    /**
     * @param  list<int>  $customerIds
     */
    private function fillEvent(Event $event, int $seats, array $customerIds): int
    {
        $ticketTypes = $event->ticketTypes->sortBy('price')->values();
        $remaining = $ticketTypes->map(fn (TicketType $type) => $type->remaining())->all();
        $sold = array_fill(0, count($remaining), 0);
        $lastSale = $event->start_at->isPast() ? $event->start_at->subHours(3) : now()->subHours(2);
        $tickets = [];
        $payments = [];
        $count = 0;

        while (array_sum($sold) < $seats) {
            $quantity = $this->pick([1 => 25, 2 => 50, 3 => 12, 4 => 13]);
            $available = array_filter([60, 26, 10, 4], fn (int $weight, int $index) => ($remaining[$index] ?? 0) >= $quantity, ARRAY_FILTER_USE_BOTH);

            if (! $available) {
                break; // kursinya hampir habis oleh pembeli lain
            }

            $index = $this->pick($available);
            $status = $this->pick(['paid' => 84, 'expired' => 10, 'failed' => 3, 'refunded' => 3]);
            $createdAt = $this->saleTime($lastSale);
            $itemId = $this->createOrder($ticketTypes[$index], $quantity, $status, $createdAt, $customerIds, $payments);
            $count++;

            if ($status === 'paid') {
                $remaining[$index] -= $quantity;
                $sold[$index] += $quantity;
            }

            if (in_array($status, ['paid', 'refunded'], true)) {
                for ($seat = 0; $seat < $quantity; $seat++) {
                    $tickets[] = [
                        'order_item_id' => $itemId,
                        'code' => 'TKT-'.Str::upper(Str::random(10)),
                        'checked_in_at' => $status === 'paid' && $event->start_at->isPast() && $this->random->getInt(1, 100) <= 90
                            ? $event->start_at->subMinutes($this->random->getInt(5, 75))
                            : null,
                        'created_at' => $createdAt,
                        'updated_at' => $createdAt,
                    ];
                }
            }
        }

        foreach (array_filter($sold) as $index => $quantity) {
            $ticketTypes[$index]->increment('sold', $quantity);
        }
        foreach (array_chunk($tickets, 200) as $rows) {
            Ticket::insert($rows);
        }
        foreach (array_chunk($payments, 200) as $rows) {
            Payment::insert($rows);
        }

        return $count;
    }

    /**
     * @param  list<int>  $customerIds
     * @param  list<array<string, mixed>>  $payments
     */
    private function createOrder(TicketType $ticketType, int $quantity, string $status, CarbonInterface $createdAt, array $customerIds, array &$payments): int
    {
        $code = 'INV-'.$createdAt->format('Ymd').'-'.Str::upper(Str::random(6));
        $total = $ticketType->price * $quantity;
        $expiresAt = $createdAt->addMinutes(config('midtrans.expiry_minutes'));
        $paidAt = in_array($status, ['paid', 'refunded'], true) ? $createdAt->addMinutes($this->random->getInt(1, 20)) : null;
        $closedAt = $paidAt ?? $expiresAt;

        $orderId = Order::insertGetId([
            'user_id' => $customerIds[$this->random->getInt(0, count($customerIds) - 1)],
            'order_code' => $code,
            'total' => $total,
            'status' => $status,
            'expires_at' => $expiresAt,
            'paid_at' => $paidAt,
            'created_at' => $createdAt,
            'updated_at' => $closedAt,
        ]);

        $transactionId = (string) Str::uuid();
        $paymentType = $this->pick(['qris' => 40, 'bank_transfer' => 35, 'gopay' => 15, 'credit_card' => 10]);
        $notifications = match ($status) {
            'paid' => ['settlement'],
            'refunded' => ['settlement', 'refund'],
            'failed' => ['cancel'],
            'expired' => [],
        };

        foreach ($notifications as $notification) {
            $payments[] = [
                'order_id' => $orderId,
                'transaction_id' => $transactionId,
                'payment_type' => $paymentType,
                'transaction_status' => $notification,
                'raw_response' => json_encode([
                    'order_id' => $code,
                    'gross_amount' => $total.'.00',
                    'transaction_status' => $notification,
                    'sample' => true,
                ]),
                'created_at' => $closedAt,
                'updated_at' => $closedAt,
            ];
        }

        return OrderItem::insertGetId([
            'order_id' => $orderId,
            'ticket_type_id' => $ticketType->id,
            'qty' => $quantity,
            'price' => $ticketType->price,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    /**
     * Makin dekat ke penjualan terakhir makin ramai, dan dini hari dipindah ke malam sebelumnya.
     */
    private function saleTime(CarbonInterface $lastSale): CarbonInterface
    {
        $minutes = (int) (self::SALES_DAYS * 1440 * ($this->random->getInt(0, 10_000) / 10_000) ** 1.5);
        $time = $lastSale->toImmutable()->subMinutes($minutes);

        return $time->hour < 7 ? $time->subHours(8) : $time;
    }

    /**
     * Pilih salah satu kunci berdasarkan bobotnya.
     *
     * @param  array<int|string, int>  $weights
     */
    private function pick(array $weights): int|string
    {
        $roll = $this->random->getInt(1, array_sum($weights));

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                break;
            }
        }

        return $key;
    }
}
