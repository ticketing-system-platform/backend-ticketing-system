<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['demo.enabled' => true]);
    Mail::fake();
    Http::preventStrayRequests();
});

function sampleEvent(string $startAt, array $quotas = [180, 80, 32, 8], string $status = 'published'): Event
{
    $event = Event::create([
        'title' => 'Konser Contoh',
        'slug' => fake()->unique()->slug(),
        'description' => 'Deskripsi',
        'venue' => 'Jakarta',
        'start_at' => now()->modify($startAt),
        'status' => $status,
    ]);
    foreach ($quotas as $index => $quota) {
        $event->ticketTypes()->create(['name' => "Jenis {$index}", 'price' => 500_000 * ($index + 1), 'quota' => $quota]);
    }

    return $event;
}

/** Pesanan lunas milik pelanggan sungguhan. */
function realOrder(TicketType $type, int $quantity): Order
{
    $order = User::factory()->create()->orders()->create([
        'order_code' => 'INV-'.fake()->unique()->numerify('########'),
        'total' => $type->price * $quantity,
        'status' => 'paid',
        'expires_at' => now(),
    ]);
    $item = $order->items()->create(['ticket_type_id' => $type->id, 'qty' => $quantity, 'price' => $type->price]);
    foreach (range(1, $quantity) as $seat) {
        $item->tickets()->create(['code' => 'TKT-'.fake()->unique()->numerify('##########')]);
    }
    $type->increment('sold', $quantity);

    return $order;
}

/** @return array<int, int> kursi pada order lunas, per jenis tiket */
function paidSeats(): array
{
    return TicketType::orderBy('id')->get()->mapWithKeys(fn (TicketType $type) => [
        $type->id => (int) $type->orderItems()->whereRelation('order', 'status', 'paid')->sum('qty'),
    ])->all();
}

test('the dashboard is filled with orders that add up', function () {
    $past = sampleEvent('-3 days', [40]);
    $next = sampleEvent('+2 weeks');
    $draft = sampleEvent('+3 weeks', status: 'draft');

    $this->artisan('demo:orders')->expectsOutputToContain('pesanan contoh dibuat.')->assertSuccessful();

    // Kuota terjual sama dengan kursi di order lunas, dan setiap kursinya punya tiket
    expect(TicketType::orderBy('id')->pluck('sold', 'id')->all())->toBe(paidSeats())
        ->and(Ticket::whereRelation('orderItem.order', 'status', 'paid')->count())->toBe(array_sum(paidSeats()))
        ->and($past->ticketTypes()->sum('sold'))->toBeGreaterThanOrEqual(34)
        ->and($next->ticketTypes()->sum('sold'))->toBeGreaterThanOrEqual(120)
        ->and($draft->ticketTypes()->sum('sold'))->toEqual(0);

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')->getJson('/api/admin/stats')->assertOk()
        ->assertJsonPath('data.revenue', (int) Order::where('status', 'paid')->with('items')->get()
            ->sum(fn (Order $order) => $order->items->sum(fn ($item) => $item->subtotal())))
        ->assertJsonPath('data.pending_orders', 0)
        ->assertJsonPath('data.refunds_needed', 0)
        ->assertJsonPath('data.tickets_checked_in', fn (int $count) => $count > 0);

    Mail::assertNothingOutgoing();
});

test('only visitors of a past concert have checked in, and no sale lies in the future', function () {
    $past = sampleEvent('-3 days', [40]);
    sampleEvent('+2 weeks');

    $this->artisan('demo:orders')->assertSuccessful();

    $checkedIn = Ticket::whereNotNull('checked_in_at')->with('orderItem.ticketType', 'orderItem.order')->get();
    expect($checkedIn->pluck('orderItem.ticketType.event_id')->unique()->all())->toBe([$past->id])
        ->and($checkedIn->every(fn (Ticket $ticket) => $ticket->checked_in_at->lt($past->start_at)
            && $ticket->orderItem->order->paid_at->lt($ticket->checked_in_at)))->toBeTrue()
        ->and(Order::where('created_at', '>', now())->orWhere('paid_at', '>', now())->exists())->toBeFalse();
});

test('running it again replaces the samples and leaves real orders alone', function () {
    $type = sampleEvent('+2 weeks')->ticketTypes()->first();
    $real = realOrder($type, 3);

    $this->artisan('demo:orders')->assertSuccessful();
    $firstRun = Order::whereKeyNot($real->id)->pluck('order_code');
    $this->artisan('demo:orders')->assertSuccessful();

    expect(Order::whereIn('order_code', $firstRun)->exists())->toBeFalse()
        ->and(Order::count())->toBe($firstRun->count() + 1)
        ->and($real->fresh()->tickets()->count())->toBe(3)
        ->and(TicketType::orderBy('id')->pluck('sold', 'id')->all())->toBe(paidSeats());
});

test('it never sells more seats than are left', function () {
    $type = sampleEvent('+2 weeks', [100])->ticketTypes()->first();
    realOrder($type, 98);

    $this->artisan('demo:orders')->assertSuccessful();

    expect($type->refresh()->sold)->toBeGreaterThan(98)->toBeLessThanOrEqual(100);
});

test('removing the samples restores the seats and deletes the sample customers', function () {
    $type = sampleEvent('+2 weeks')->ticketTypes()->first();
    $real = realOrder($type, 3);
    $this->artisan('demo:orders')->assertSuccessful();

    config(['demo.enabled' => false]); // tetap bisa dibersihkan setelah mode demo dimatikan
    $this->artisan('demo:orders --remove')->expectsOutputToContain('pesanan contoh dihapus.')->assertSuccessful();

    expect(Order::pluck('id')->all())->toBe([$real->id])
        ->and(User::pluck('id')->all())->toBe([$real->user_id])
        ->and(TicketType::sum('sold'))->toEqual(3);
});

test('nothing is created while demo mode is off', function () {
    config(['demo.enabled' => false]);
    sampleEvent('+2 weeks');

    $this->artisan('demo:orders')->expectsOutputToContain('Mode demo tidak aktif')->assertSuccessful();

    expect(Order::count())->toBe(0)->and(User::count())->toBe(0);
});

test('sample customers cannot sign in with the shared demo password', function () {
    sampleEvent('+2 weeks');
    $this->artisan('demo:orders')->assertSuccessful();

    $this->postJson('/api/login', ['email' => User::where('role', 'customer')->first()->email, 'password' => 'password'])
        ->assertUnprocessable();
});

test('the other scheduled jobs leave the samples alone', function () {
    sampleEvent('+2 weeks');
    $this->artisan('demo:orders')->assertSuccessful();
    $count = Order::count();
    $this->travel(2)->days();

    $this->artisan('orders:expire')->assertSuccessful();
    $this->artisan('demo:cleanup')->assertSuccessful();

    expect(Order::count())->toBe($count);
    Mail::assertNothingOutgoing();
});

test('the daily refresh waits until the samples have been created once', function () {
    sampleEvent('+2 weeks');
    $refresh = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains($event->command, 'demo:orders'));

    expect($refresh->filtersPass(app()))->toBeFalse();
    $this->artisan('demo:orders')->assertSuccessful();
    expect($refresh->filtersPass(app()))->toBeTrue();
});
