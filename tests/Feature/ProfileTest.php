<?php

use App\Models\Event;
use App\Models\User;
use Database\Seeders\ConcertSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('profile preferences and favorite concerts belong to the signed in account only', function () {
    $this->seed(ConcertSeeder::class);
    $user = User::factory()->create(['role' => 'customer']);
    $other = User::factory()->create();
    $ids = Event::query()->limit(2)->pluck('id')->all();

    $this->patchJson('/api/me', ['name' => 'Anita'])->assertUnauthorized();
    $this->actingAs($user)->patchJson('/api/me', [
        'name' => 'Anita', 'role' => 'admin', 'email' => 'other@example.test',
        'genres' => ['Jazz', 'Orkestra'], 'reminders_enabled' => false, 'favorites' => $ids,
    ])->assertOk()->assertJsonPath('data.role', 'customer')->assertJsonPath('data.email', $user->email);

    $this->getJson('/api/me')->assertJsonPath('data.name', 'Anita')->assertJsonPath('data.genres', ['Jazz', 'Orkestra'])
        ->assertJsonPath('data.reminders_enabled', false)->assertJsonCount(2, 'data.favorites');
    $this->actingAs($other)->getJson('/api/me')->assertJsonPath('data.favorites', [])->assertJsonPath('data.genres', []);
    $this->actingAs($user)->patchJson('/api/me', ['favorites' => []])->assertJsonPath('data.favorites', [])
        ->assertJsonPath('data.genres', ['Jazz', 'Orkestra']);
});

test('invalid preferences and unpublished concerts cannot be saved', function () {
    $this->seed(ConcertSeeder::class);
    $user = User::factory()->create();
    $event = Event::firstOrFail();
    $event->update(['status' => 'draft']);
    $this->actingAs($user)->patchJson('/api/me', [
        'name' => '', 'genres' => ['Elektronik'], 'favorites' => [$event->id], 'reminders_enabled' => 'tidak',
    ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'genres.0', 'favorites', 'reminders_enabled']);
    $this->assertDatabaseCount('event_user', 0);
});
