<?php

use App\Models\Event;
use App\Models\User;
use Database\Seeders\ConcertSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the demo catalog publishes 56 concerts across 2027 with unique local banners and four ticket classes each', function () {
    $this->travelTo('2026-11-05 13:00:00');
    $this->seed();

    $response = $this->getJson('/api/events');

    $response->assertOk()
        ->assertJsonCount(56, 'data')
        ->assertJsonPath('data.0.title', 'Midnight Jazz Royale')
        ->assertJsonPath('data.0.start_at', '2027-01-16T13:00:00.000000Z')
        ->assertJsonPath('data.0.min_price', 750_000)
        ->assertJsonPath('data.55.title', 'Orkestra Malam Tahun Baru')
        ->assertJsonPath('data.55.start_at', '2027-12-31T14:00:00.000000Z');

    $events = collect($response->json('data'));
    $dates = $events->pluck('start_at');
    expect($dates->unique())->toHaveCount(56)
        ->and($dates->map(fn (string $date): string => substr($date, 0, 7))->unique()->values()->all())
        ->toBe(array_map(fn (int $month): string => sprintf('2027-%02d', $month), range(1, 12)));

    $images = [];
    foreach ($events as $event) {
        expect($event['banner_url'])->toStartWith(asset('images/concerts/'));
        $path = public_path(parse_url($event['banner_url'], PHP_URL_PATH));
        expect($path)->toBeFile();
        if ($event['start_at'] >= '2027-03-01') {
            expect($event['banner_url'])->toEndWith("/2027/{$event['slug']}.webp");
        }
        $thumbnail = public_path(parse_url($event['banner_thumb_url'], PHP_URL_PATH));
        expect($thumbnail)->toBeFile()
            ->and(filesize($thumbnail))->toBeLessThan(filesize($path));
        $images[] = hash_file('sha256', $path);
        $prices = array_column($event['ticket_types'], 'price');
        expect($prices)->toHaveCount(4)
            ->toBe(collect($prices)->unique()->sort()->values()->all())
            ->and(min($prices))->toBeGreaterThan(0);
        expect(array_column($event['ticket_types'], 'name'))->toEqualCanonicalizing(['Reguler', 'VIP', 'VVIP', 'Royal']);
    }
    expect(array_unique($images))->toHaveCount(56);
});

test('seeding again preserves existing accounts, concert edits and sold tickets', function () {
    $admin = User::factory()->create(['email' => 'admin@tiket.test', 'name' => 'Admin Lokal', 'role' => 'admin']);
    $this->seed();
    $concert = Event::where('slug', 'orkestra-malam-tahun-baru')->firstOrFail();
    $concert->update(['status' => 'draft']);
    $ticket = $concert->ticketTypes()->where('name', 'Royal')->firstOrFail();
    $ticket->update(['sold' => 2]);

    $this->seed();

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('events', 56);
    $this->assertDatabaseCount('ticket_types', 224);
    $this->assertDatabaseHas('users', ['id' => $admin->id, 'name' => 'Admin Lokal']);
    $this->assertDatabaseHas('events', ['id' => $concert->id, 'status' => 'draft']);
    $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'sold' => 2]);
});

test('the concert catalog archives only untouched demo events and keeps their ticket records', function () {
    $this->travelTo('2026-11-05 13:00:00');
    $legacy = Event::create([
        'title' => 'Workshop UI/UX',
        'slug' => 'workshop-uiux',
        'venue' => 'Dago',
        'description' => 'Workshop',
        'start_at' => now()->addWeeks(3),
        'status' => 'published',
        'banner' => 'https://picsum.photos/seed/workshop-uiux/1200/600',
    ]);
    $ticket = $legacy->ticketTypes()->create(['name' => 'Peserta', 'price' => 75_000, 'quota' => 40, 'sold' => 1]);
    $edited = $legacy->replicate();
    $edited->fill([
        'title' => 'Tech Conference Indonesia',
        'slug' => 'tech-conference-indonesia',
        'banner' => 'https://picsum.photos/seed/tech-conference-indonesia/1200/600',
    ])->save();
    $this->travel(1)->day();
    $edited->update(['venue' => 'Lokasi baru']);

    $this->seed(ConcertSeeder::class);

    $this->assertDatabaseHas('events', ['id' => $legacy->id, 'status' => 'draft']);
    $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'event_id' => $legacy->id, 'sold' => 1]);
    $this->assertDatabaseHas('events', ['id' => $edited->id, 'status' => 'published']);
});
