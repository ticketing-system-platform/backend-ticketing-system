<?php

use App\Mail\PaymentSuccessMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function concertTicket(array $event = [], array $type = []): TicketType
{
    return Event::create([
        'title' => 'Konser Uji',
        'slug' => fake()->unique()->slug(),
        'description' => 'Deskripsi',
        'venue' => 'Jakarta',
        'start_at' => now()->addMonth(),
        'status' => 'published',
        ...$event,
    ])->ticketTypes()->create(['name' => 'Reguler', 'price' => 100000, 'quota' => 5, ...$type]);
}

/** Order yang menahan kuota, seperti hasil checkout. */
function heldOrder(TicketType $type, int $qty = 2): Order
{
    $order = User::factory()->create()->orders()->create([
        'order_code' => 'INV-'.fake()->unique()->numerify('########'),
        'total' => $type->price * $qty,
        'status' => 'pending',
        'expires_at' => now()->addMinutes(30),
    ]);
    $order->items()->create(['ticket_type_id' => $type->id, 'qty' => $qty, 'price' => $type->price]);
    $type->increment('sold', $qty);

    return $order;
}

function notifyMidtrans(Order $order, string $status, array $extra = []): TestResponse
{
    config(['midtrans.server_key' => 'kunci-uji', 'midtrans.signature_key' => 'kunci-uji']);
    $amount = $order->total.'.00';

    return test()->postJson('/api/midtrans/notification', [
        'order_id' => $order->order_code,
        'status_code' => '200',
        'gross_amount' => $amount,
        'transaction_status' => $status,
        'transaction_id' => 'trx-1',
        'signature_key' => hash('sha512', $order->order_code.'200'.$amount.'kunci-uji'),
        ...$extra,
    ])->assertOk();
}

test('a denied attempt keeps the order payable and a later settlement issues the tickets', function () {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type);

    notifyMidtrans($order, 'deny', ['transaction_id' => 'trx-ditolak']);
    expect($order->refresh()->status)->toBe('pending')
        ->and($type->refresh()->sold)->toBe(2);

    notifyMidtrans($order, 'settlement');
    expect($order->refresh()->status)->toBe('paid')
        ->and($order->tickets()->count())->toBe(2)
        ->and($type->refresh()->sold)->toBe(2);
});

test('a payment that arrives after the order was closed reclaims the quota and issues tickets once', function (string $closing) {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type);
    notifyMidtrans($order, $closing, ['transaction_id' => 'trx-lama']);
    expect($type->refresh()->sold)->toBe(0);

    notifyMidtrans($order, 'settlement');
    notifyMidtrans($order, 'settlement');

    expect($order->refresh()->status)->toBe('paid')
        ->and($order->tickets()->count())->toBe(2)
        ->and($type->refresh()->sold)->toBe(2);
    Mail::assertQueued(PaymentSuccessMail::class, 1);
})->with(['expire', 'cancel']);

test('a late payment without available seats is flagged for refund instead of overselling', function (array $change) {
    Mail::fake();
    Log::spy();
    $type = concertTicket();
    $order = heldOrder($type);
    notifyMidtrans($order, 'expire');
    $type->update($change['type'] ?? []);
    $type->event->update($change['event'] ?? []);
    $sold = $type->refresh()->sold;

    notifyMidtrans($order, 'settlement');

    expect($order->refresh()->status)->toBe('expired')
        ->and($order->tickets()->count())->toBe(0)
        ->and($type->refresh()->sold)->toBe($sold);
    Log::shouldHaveReceived('critical')->once();

    $admin = User::factory()->create(['role' => 'admin']);
    heldOrder($type, 1);
    $this->actingAs($admin, 'sanctum')->getJson('/api/admin/orders?status=needs_refund')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.order_code', $order->order_code)
        ->assertJsonPath('data.0.needs_refund', true);
    $this->getJson('/api/admin/stats')->assertJsonPath('data.refunds_needed', 1);

    notifyMidtrans($order, 'refund');
    expect($order->refresh()->status)->toBe('refunded');
    $this->getJson('/api/admin/stats')->assertJsonPath('data.refunds_needed', 0);
})->with([
    'sold out' => [['type' => ['sold' => 4]]],
    'withdrawn concert' => [['event' => ['status' => 'draft']]],
    'concert already started' => [['event' => ['start_at' => '2026-01-01 19:00:00']]],
]);

test('a full refund voids the tickets and returns only seats that were not used', function (string $status) {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type);
    notifyMidtrans($order, 'settlement');
    [$used, $unused] = $order->tickets()->get()->all();
    $used->update(['checked_in_at' => now()]);

    notifyMidtrans($order, $status);
    notifyMidtrans($order, $status);

    expect($order->refresh()->status)->toBe('refunded')
        ->and($type->refresh()->sold)->toBe(1);
    $this->actingAs($order->user, 'sanctum')->getJson('/api/my-tickets')->assertJsonCount(0, 'data');

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
        ->postJson('/api/admin/checkin', ['code' => $unused->code, 'event_id' => $type->event_id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Tiket ini sudah direfund dan tidak berlaku.');
    expect($unused->refresh()->checked_in_at)->toBeNull();
    $this->getJson('/api/admin/stats')
        ->assertJsonPath('data.revenue', 0)
        ->assertJsonPath('data.tickets_issued', 0);
})->with(['refund', 'chargeback', 'voided card payment' => 'cancel']);

test('a partial refund or a cancelled other attempt leaves paid tickets valid', function (string $status, string $transaction) {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type);
    notifyMidtrans($order, 'settlement');

    notifyMidtrans($order, $status, ['transaction_id' => $transaction]);

    expect($order->refresh()->status)->toBe('paid')
        ->and($type->refresh()->sold)->toBe(2);
})->with([['partial_refund', 'trx-1'], ['cancel', 'trx-percobaan-lain']]);

test('a concert that has started leaves the catalog and can no longer be bought', function () {
    $this->mock(MidtransService::class)->shouldNotReceive('createSnapToken');
    $this->freezeTime();
    $started = concertTicket(['title' => 'Sudah Mulai', 'start_at' => now()]);
    $next = concertTicket(['title' => 'Segera', 'start_at' => now()->addMinute()]);

    $this->getJson('/api/events')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $next->event_id);
    $this->getJson('/api/events/'.$started->event->slug)->assertOk()->assertJsonPath('data.on_sale', false);

    $this->actingAs(User::factory()->create(), 'sanctum')
        ->postJson('/api/checkout', ['items' => [['ticket_type_id' => $started->id, 'qty' => 1]]])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Penjualan tiket Sudah Mulai sudah ditutup.');
    expect($started->refresh()->sold)->toBe(0);
});

test('one account can hold at most three unpaid orders', function () {
    $this->mock(MidtransService::class)->shouldReceive('createSnapToken')->times(4)->andReturn('token');
    $user = User::factory()->create();
    $type = concertTicket(type: ['quota' => 10]);
    $body = ['items' => [['ticket_type_id' => $type->id, 'qty' => 1]]];
    $this->actingAs($user, 'sanctum');

    foreach (range(1, 3) as $attempt) {
        $this->postJson('/api/checkout', $body)->assertCreated();
    }
    $this->postJson('/api/checkout', $body)->assertUnprocessable()->assertJsonValidationErrors('items');
    expect($type->refresh()->sold)->toBe(3);

    $user->orders()->first()->update(['status' => 'paid']);
    $this->postJson('/api/checkout', $body)->assertCreated();
});

test('checkout returns 429 after ten requests in a minute', function () {
    $this->actingAs(User::factory()->create(), 'sanctum');

    foreach (range(1, 10) as $attempt) {
        $this->postJson('/api/checkout')->assertUnprocessable();
    }
    $this->postJson('/api/checkout')->assertTooManyRequests();
});

test('five failed logins block that account for a minute without blocking others', function () {
    $user = User::factory()->create(['email' => 'target@example.test']);
    $other = User::factory()->create();
    $login = fn (string $email, string $password) => $this->postJson('/api/login', compact('email', 'password'));

    foreach (range(1, 5) as $attempt) {
        $login($user->email, 'salah')->assertUnprocessable();
    }
    $login('TARGET@example.test', 'password')->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Terlalu banyak percobaan.'));
    $login($other->email, 'password')->assertOk();

    $this->travel(61)->seconds();
    $login($user->email, 'password')->assertOk();
});

test('successful logins do not count toward the limit', function () {
    $user = User::factory()->create();

    foreach (range(1, 8) as $attempt) {
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    }
});

test('two scanners reading the same ticket at once cannot both admit it', function () {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type, 1);
    notifyMidtrans($order, 'settlement');
    $ticket = $order->tickets()->sole();
    // Petugas lain berhasil tepat setelah permintaan ini membaca tiketnya
    Ticket::retrieved(fn (Ticket $read) => DB::table('tickets')->where('id', $read->id)
        ->whereNull('checked_in_at')->update(['checked_in_at' => '2026-12-01 19:00:00']));

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
        ->postJson('/api/admin/checkin', ['code' => $ticket->code, 'event_id' => $type->event_id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Tiket sudah dipakai check-in pada 01/12/2026 19:00.')
        ->assertJsonPath('data.code', $ticket->code);
});

test('check-in rejects a ticket for a different concert and requires a concert', function () {
    Mail::fake();
    $type = concertTicket(['title' => 'Konser Pemilik Tiket']);
    $gate = concertTicket();
    $order = heldOrder($type, 1);
    notifyMidtrans($order, 'settlement');
    $ticket = $order->tickets()->sole();
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum');

    $this->postJson('/api/admin/checkin', ['code' => $ticket->code, 'event_id' => $gate->event_id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Tiket ini untuk konser lain: Konser Pemilik Tiket.')
        ->assertJsonMissingPath('data');
    $this->postJson('/api/admin/checkin', ['code' => $ticket->code])->assertJsonValidationErrors('event_id');
    expect($ticket->refresh()->checked_in_at)->toBeNull();
});

test('ticket types cannot be free because Midtrans rejects zero amounts', function () {
    $type = concertTicket();
    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum');
    $free = ['name' => 'Gratis', 'price' => 0, 'quota' => 10];
    $error = ['price' => 'Harga harus lebih dari Rp0'];

    $this->postJson('/api/admin/ticket-types', [...$free, 'event_id' => $type->event_id])
        ->assertUnprocessable()->assertJsonValidationErrors($error);
    $this->putJson("/api/admin/ticket-types/{$type->id}", $free)
        ->assertUnprocessable()->assertJsonValidationErrors($error);
    expect(TicketType::pluck('price')->all())->toBe([100000]);

    $this->putJson("/api/admin/ticket-types/{$type->id}", [...$free, 'price' => 1])
        ->assertOk()->assertJsonPath('data.price', 1);
});

/** Jawaban API status Midtrans untuk sebuah order. */
function midtransStatus(Order $order, string $status, array $extra = []): array
{
    return [
        'order_id' => $order->order_code,
        'status_code' => '200',
        'gross_amount' => $order->total.'.00',
        'transaction_status' => $status,
        'transaction_id' => 'trx-1',
        'payment_type' => 'bank_transfer',
        ...$extra,
    ];
}

it('membaca status dari Midtrans saat webhook tidak pernah sampai', function () {
    Mail::fake();
    $order = heldOrder(concertTicket());
    Http::fake(['api.sandbox.midtrans.com/*' => Http::response(midtransStatus($order, 'settlement'))]);

    foreach ([1, 2] as $visit) {
        $this->actingAs($order->user)->getJson("/api/orders/{$order->order_code}")
            ->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonCount(2, 'data.items.0.tickets');
    }
    // Webhook yang datang belakangan tidak menerbitkan tiket lagi
    notifyMidtrans($order, 'settlement');

    expect(Ticket::count())->toBe(2)->and($order->payments()->count())->toBe(1);
    Mail::assertQueued(PaymentSuccessMail::class, 1);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === "https://api.sandbox.midtrans.com/v2/{$order->order_code}/status");
});

it('menampilkan tiket di Tiket Saya walaupun webhook tidak sampai', function () {
    Mail::fake();
    $type = concertTicket();
    $order = heldOrder($type);
    $other = heldOrder($type, 1);
    Http::fake(["*/{$order->order_code}/status" => Http::response(midtransStatus($order, 'settlement'))]);

    $this->actingAs($order->user)->getJson('/api/my-tickets')->assertOk()->assertJsonCount(2, 'data');

    expect($other->fresh()->status)->toBe('pending');
    Http::assertSentCount(1);
});

it('tidak menandai kedaluwarsa pesanan yang sudah dibayar', function () {
    Mail::fake();
    $type = concertTicket();
    [$paid, $unpaid] = [heldOrder($type), heldOrder($type, 1)];
    Order::query()->update(['expires_at' => now()->subMinutes(6)]);
    Http::fake([
        "*/{$paid->order_code}/status" => Http::response(midtransStatus($paid, 'settlement')),
        '*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."]),
    ]);

    $this->artisan('orders:expire')->assertSuccessful();

    expect($paid->fresh()->status)->toBe('paid')
        ->and($unpaid->fresh()->status)->toBe('expired')
        ->and($type->fresh()->sold)->toBe(2);
});

it('tetap menampilkan pesanan pending bila Midtrans belum memberi hasil akhir', function (Closure $reply) {
    $order = heldOrder(concertTicket());
    Http::fake(['*' => $reply($order)]);

    // Berkali-kali, karena halaman status bertanya terus selama order pending
    foreach ([0, 5] as $seconds) {
        $this->travel($seconds)->seconds();
        $this->actingAs($order->user)->getJson("/api/orders/{$order->order_code}")
            ->assertOk()->assertJsonPath('data.status', 'pending');
    }

    expect($order->payments()->count())->toBe(0)->and(Ticket::count())->toBe(0);
})->with([
    'belum dibayar' => fn () => fn (Order $order) => Http::response(midtransStatus($order, 'pending')),
    'percobaan ditolak' => fn () => fn (Order $order) => Http::response(midtransStatus($order, 'deny')),
    'kartu ditinjau' => fn () => fn (Order $order) => Http::response(midtransStatus($order, 'capture', ['fraud_status' => 'challenge'])),
    'nominal berbeda' => fn () => fn (Order $order) => Http::response(midtransStatus($order, 'settlement', ['gross_amount' => '1.00'])),
    'order lain' => fn () => fn (Order $order) => Http::response(midtransStatus($order, 'settlement', ['order_id' => 'INV-LAIN'])),
    'belum ada transaksi' => fn () => fn () => Http::response(['status_code' => '404']),
    'Midtrans galat' => fn () => fn () => Http::response('<html>', 502),
    'Midtrans tidak bisa dihubungi' => fn () => fn () => Http::failedConnection(),
]);
