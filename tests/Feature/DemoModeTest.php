<?php

use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['demo.enabled' => true]));

function demoAdmin(): User
{
    return User::factory()->create(['email' => 'admin@tiket.test', 'role' => 'admin']);
}

function demoCustomer(): User
{
    return User::factory()->create(['email' => 'budi@tiket.test', 'name' => 'Budi Customer', 'role' => 'customer']);
}

function demoTicketType(array $type = []): TicketType
{
    return Event::create([
        'title' => 'Konser Demo',
        'slug' => fake()->unique()->slug(),
        'description' => 'Deskripsi',
        'venue' => 'Jakarta',
        'start_at' => now()->addMonth(),
        'status' => 'published',
    ])->ticketTypes()->create(['name' => 'Reguler', 'price' => 100000, 'quota' => 100, ...$type]);
}

/** Order yang masih memegang kuota, lengkap dengan tiketnya bila sudah lunas. */
function demoOrder(User $user, TicketType $type, string $status = 'paid', int $qty = 2): Order
{
    $order = $user->orders()->create([
        'order_code' => 'INV-'.fake()->unique()->numerify('########'),
        'total' => $type->price * $qty,
        'status' => $status,
        'snap_token' => 'token-rahasia',
        'expires_at' => now()->addMinutes(30),
    ]);
    $item = $order->items()->create(['ticket_type_id' => $type->id, 'qty' => $qty, 'price' => $type->price]);

    if (in_array($status, ['paid', 'pending'], true)) {
        $type->increment('sold', $qty);
    }
    if ($status === 'paid') {
        foreach (range(1, $qty) as $seat) {
            $item->tickets()->create(['code' => 'TKT-'.fake()->unique()->numerify('##########')]);
        }
    }

    return $order;
}

test('the login page can ask whether demo accounts are offered', function (bool $enabled) {
    config(['demo.enabled' => $enabled]);

    $this->getJson('/api/demo')->assertOk()->assertExactJson(['data' => ['enabled' => $enabled]]);
})->with([true, false]);

test('the demo admin can open every admin page', function () {
    $type = demoTicketType();
    $this->actingAs(demoAdmin(), 'sanctum');

    foreach ([
        'events', "events/{$type->event_id}", 'ticket-types', "ticket-types/{$type->id}", 'orders', 'stats',
    ] as $page) {
        $this->getJson("/api/admin/{$page}")->assertOk();
    }
});

test('the demo admin receives 403 for every change and nothing is saved', function (string $method, string $path) {
    Storage::fake('public');
    $type = demoTicketType();
    $before = [Event::all()->toArray(), TicketType::all()->toArray()];

    $this->actingAs(demoAdmin(), 'sanctum')
        ->json($method, strtr("/api/admin/{$path}", ['{event}' => $type->event_id, '{type}' => $type->id]), [
            'title' => 'Diubah', 'description' => 'Diubah', 'venue' => 'Diubah', 'start_at' => '2027-12-01 19:00',
            'status' => 'draft', 'banner' => UploadedFile::fake()->create('banner.jpg', 10, 'image/jpeg'),
            'name' => 'Diubah', 'price' => 1, 'quota' => 1, 'event_id' => $type->event_id,
        ])
        ->assertForbidden()
        ->assertExactJson(['message' => 'Mode demo: perubahan tidak disimpan.']);

    expect([Event::all()->toArray(), TicketType::all()->toArray()])->toBe($before);
    Storage::disk('public')->assertDirectoryEmpty('/');
})->with([
    'add event' => ['POST', 'events'],
    'edit event' => ['PUT', 'events/{event}'],
    'edit event partially' => ['PATCH', 'events/{event}'],
    'delete event' => ['DELETE', 'events/{event}'],
    'add ticket type' => ['POST', 'ticket-types'],
    'edit ticket type' => ['PUT', 'ticket-types/{type}'],
    'delete ticket type' => ['DELETE', 'ticket-types/{type}'],
]);

test('the event form sent as POST with a spoofed method is also blocked', function () {
    $type = demoTicketType();

    $this->actingAs(demoAdmin(), 'sanctum')
        ->post("/api/admin/events/{$type->event_id}", ['_method' => 'PUT', 'title' => 'Diubah'])
        ->assertForbidden();

    expect($type->event->refresh()->title)->toBe('Konser Demo');
});

test('a private admin keeps full access while demo mode is on', function () {
    $type = demoTicketType();

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
        ->putJson("/api/admin/ticket-types/{$type->id}", ['name' => 'VIP', 'price' => 200000, 'quota' => 50])
        ->assertOk();

    expect($type->refresh()->name)->toBe('VIP');
});

test('the seeded accounts are not restricted while demo mode is off', function () {
    config(['demo.enabled' => false]);
    $type = demoTicketType();
    $customer = User::factory()->create(['email' => 'pungkas@example.test']);
    demoOrder($customer, $type);

    $this->actingAs(demoAdmin(), 'sanctum')->deleteJson('/api/admin/events/'.demoTicketType()->event_id)->assertOk();
    $this->getJson('/api/admin/orders?search=pungkas@')->assertJsonPath('data.0.user.email', 'pungkas@example.test');
    $this->getJson('/api/me')->assertJsonPath('data.is_demo', false);

    $this->actingAs(demoCustomer(), 'sanctum')->patchJson('/api/me', ['name' => 'Budi Baru'])->assertOk();
});

test('a demo scan shows the ticket without using it up', function () {
    $type = demoTicketType();
    $ticket = demoOrder(demoCustomer(), $type, qty: 1)->tickets()->sole();
    $body = ['code' => $ticket->code, 'event_id' => $type->event_id];
    $this->actingAs(demoAdmin(), 'sanctum');

    foreach (['visitor one', 'visitor two'] as $visitor) {
        $this->postJson('/api/admin/checkin', $body)
            ->assertOk()
            ->assertJsonPath('message', 'Check-in berhasil (mode demo, tidak disimpan).')
            ->assertJsonPath('data.code', $ticket->code)
            ->assertJsonPath('data.checked_in_at', fn (?string $time) => $time !== null);
    }
    expect($ticket->refresh()->checked_in_at)->toBeNull();

    $ticket->update(['checked_in_at' => '2026-12-01 19:00:00']);
    $this->postJson('/api/admin/checkin', $body)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Tiket sudah dipakai check-in pada 01/12/2026 19:00.');
});

test('customer emails and payment tokens stay hidden from the demo admin', function () {
    $customer = User::factory()->create(['email' => 'pungkas@example.test', 'name' => 'Pungkas']);
    $order = demoOrder($customer, demoTicketType(), 'pending');
    $this->actingAs(demoAdmin(), 'sanctum');

    $this->getJson('/api/admin/orders')->assertOk()
        ->assertJsonPath('data.0.user.email', 'pu***@example.test')
        ->assertJsonMissingPath('data.0.snap_token');
    $this->getJson('/api/admin/stats')->assertOk()
        ->assertJsonPath('data.recent_orders.0.user.email', 'pu***@example.test');
    $this->getJson('/api/me')->assertJsonPath('data.email', 'admin@tiket.test')->assertJsonPath('data.is_demo', true);

    // Pencarian tidak boleh dipakai untuk menebak email yang disamarkan
    $this->getJson('/api/admin/orders?search=pungkas@example')->assertJsonCount(0, 'data');
    $this->getJson("/api/admin/orders?search={$order->order_code}")->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/orders?search=Pungkas')->assertJsonCount(1, 'data');

    $this->actingAs($customer, 'sanctum')->getJson("/api/orders/{$order->order_code}")
        ->assertJsonPath('data.snap_token', 'token-rahasia');
});

test('the demo name is locked while preferences can still be tried', function () {
    $budi = demoCustomer();
    $this->actingAs($budi, 'sanctum');

    $this->patchJson('/api/me', ['name' => 'Kata Kasar'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'Nama akun demo tidak bisa diubah.');
    $this->patchJson('/api/me', ['name' => 'Budi Customer', 'genres' => ['Jazz']])
        ->assertOk()
        ->assertJsonPath('data.genres', ['Jazz']);

    expect($budi->refresh()->name)->toBe('Budi Customer');
});

test('nobody can request or use a password reset for a demo account', function () {
    Mail::fake();
    $admin = demoAdmin();
    $message = 'Kata sandi akun demo tidak bisa diganti.';

    foreach (['first request', 'repeated request'] as $attempt) {
        $this->postJson('/api/forgot-password', ['email' => 'admin@tiket.test'])
            ->assertForbidden()->assertJsonPath('message', $message);
    }
    Mail::assertNotQueued(ResetPasswordMail::class);

    // Tautan yang dibuat sebelum mode demo dinyalakan
    $this->postJson('/api/reset-password', [
        'token' => Password::createToken($admin), 'email' => $admin->email,
        'password' => 'diambil-alih', 'password_confirmation' => 'diambil-alih',
    ])->assertForbidden()->assertJsonPath('message', $message);
    expect(Hash::check('password', $admin->refresh()->password))->toBeTrue();
});

test('demo accounts are not asked to verify an address without an inbox', function () {
    Mail::fake();
    $budi = User::factory()->unverified()->create(['email' => 'budi@tiket.test']);
    $this->actingAs($budi, 'sanctum');

    $this->getJson('/api/me')->assertJsonPath('data.email_verified', true);
    $this->postJson('/api/email/verification-notification')->assertOk();

    Mail::assertNotQueued(VerifyEmailMail::class);
});

test('three abandoned orders do not block the next visitor of the shared customer account', function () {
    config(['demo.max_pending_orders' => 4]);
    $this->mock(MidtransService::class)->shouldReceive('createSnapToken')->once()->andReturn('token');
    $budi = demoCustomer();
    $type = demoTicketType();
    foreach (range(1, 3) as $abandoned) {
        demoOrder($budi, $type, 'pending', 1);
    }
    $body = ['items' => [['ticket_type_id' => $type->id, 'qty' => 1]]];
    $this->actingAs($budi, 'sanctum');

    $this->postJson('/api/checkout', $body)->assertCreated();
    $this->postJson('/api/checkout', $body)->assertUnprocessable()
        ->assertJsonPath('message', fn (string $message) => str_contains($message, '4 pesanan'));
});

test('the daily cleanup removes old demo orders and gives their seats back', function () {
    config(['demo.kept_orders' => 1]);
    $this->freezeTime();
    $budi = demoCustomer();
    $visitor = User::factory()->create();
    $type = demoTicketType();

    $this->travelTo(now()->subDays(3));
    $removed = [demoOrder($budi, $type, qty: 5), demoOrder($budi, $type, 'expired', 3)];
    $removed[0]->tickets()->first()->update(['checked_in_at' => now()]);
    // Direfund setelah satu dari dua kursinya dipakai, jadi satu kursi masih tercatat terjual
    $refunded = demoOrder($budi, $type);
    $refunded->tickets()->first()->update(['checked_in_at' => now()]);
    $refunded->update(['status' => 'refunded']);
    $refunded->releaseQuota();
    $removed[] = $refunded;
    $kept = [demoOrder($visitor, $type, qty: 4)];
    $this->travel(1)->days();
    $kept[] = demoOrder($budi, $type, qty: 2); // pesanan lunas Budi yang terbaru
    $kept[] = demoOrder($budi, $type, 'pending', 1);
    $this->travel(2)->days();
    $kept[] = demoOrder($budi, $type, 'failed', 1); // belum sehari
    expect($type->refresh()->sold)->toBe(5 + 1 + 4 + 2 + 1);

    $this->artisan('demo:cleanup')->expectsOutputToContain('3 pesanan akun demo dihapus.')->assertSuccessful();

    expect(Order::pluck('id')->sort()->values()->all())->toBe(collect($kept)->pluck('id')->all())
        ->and($type->refresh()->sold)->toBe(4 + 2 + 1)
        ->and(Ticket::count())->toBe(4 + 2);
});

test('the cleanup never touches orders while demo mode is off', function () {
    config(['demo.enabled' => false, 'demo.kept_orders' => 0]);
    $type = demoTicketType();
    $this->travel(-3)->days();
    demoOrder(demoCustomer(), $type);
    $this->travelBack();

    $this->artisan('demo:cleanup')->expectsOutputToContain('Mode demo tidak aktif')->assertSuccessful();

    expect(Order::count())->toBe(1)->and($type->refresh()->sold)->toBe(2);
});

test('user:admin creates a private admin who can sign in', function () {
    $this->artisan('user:admin', ['email' => 'pemilik@example.test', 'name' => 'Pemilik'])
        ->expectsQuestion('Password untuk pemilik@example.test', 'rahasia-sekali')
        ->assertSuccessful();

    $this->postJson('/api/login', ['email' => 'pemilik@example.test', 'password' => 'rahasia-sekali'])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonPath('data.name', 'Pemilik')
        ->assertJsonPath('data.is_demo', false);
});

test('user:admin promotes an existing customer only after confirmation', function () {
    $user = User::factory()->create(['email' => 'pemilik@example.test', 'role' => 'customer']);
    $user->createToken('auth');
    $question = 'pemilik@example.test sudah terdaftar sebagai customer. Jadikan admin dan ganti password-nya?';

    $this->artisan('user:admin', ['email' => $user->email])->expectsConfirmation($question, 'no')->assertFailed();
    expect($user->refresh()->role)->toBe('customer')->and($user->tokens()->count())->toBe(1);

    $this->artisan('user:admin', ['email' => $user->email])
        ->expectsConfirmation($question, 'yes')
        ->expectsQuestion('Password untuk pemilik@example.test', 'rahasia-sekali')
        ->assertSuccessful();
    expect($user->refresh()->role)->toBe('admin')
        ->and(Hash::check('rahasia-sekali', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0);
});

test('user:admin rejects an invalid address and an existing admin', function (string $email, string $message) {
    demoAdmin();

    $this->artisan('user:admin', ['email' => $email])->expectsOutputToContain($message)->assertFailed();

    expect(User::count())->toBe(1);
})->with([
    'invalid address' => ['bukan-email', 'Format email tidak valid.'],
    'existing admin' => ['admin@tiket.test', 'Akun ini sudah menjadi admin.'],
]);
