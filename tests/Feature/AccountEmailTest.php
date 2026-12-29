<?php

use App\Mail\AccountMail;
use App\Mail\OrderMailDelivery;
use App\Mail\ResetPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\Event;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const INVALID_LINK = 'Tautan sudah kedaluwarsa atau tidak berlaku. Minta tautan baru.';

/** Alamat API yang dipanggil halaman frontend saat tautan verifikasi dibuka. */
function verificationApi(User $user): string
{
    return '/api/email/verify'.Str::after((new VerifyEmailMail($user))->link(), '/verifikasi-email');
}

function newPassword(User $user, string $token, array $extra = []): array
{
    return [
        'token' => $token, 'email' => $user->email,
        'password' => 'sandi-baru-1', 'password_confirmation' => 'sandi-baru-1', ...$extra,
    ];
}

test('forgot password gives the same answer whether or not the account exists', function () {
    Mail::fake();
    $user = User::factory()->create();

    $known = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
    $unknown = $this->postJson('/api/forgot-password', ['email' => 'tidak-ada@example.test'])->assertOk();
    $repeated = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

    expect($unknown->json())->toBe($known->json())->and($repeated->json())->toBe($known->json());
    // Permintaan kedua dalam satu menit tidak mengirim email lagi
    Mail::assertQueuedCount(1);
    Mail::assertQueued(ResetPasswordMail::class, fn ($mail) => $mail->hasTo($user->email)
        && Password::tokenExists($user, $mail->token));
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'tidak-ada@example.test']);
    $this->postJson('/api/forgot-password', ['email' => 'bukan-email'])->assertJsonValidationErrors('email');
});

test('reset requests for one address are limited even from different networks', function () {
    Mail::fake();
    foreach (range(1, 6) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
            ->postJson('/api/forgot-password', ['email' => 'korban@example.test'])->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->postJson('/api/forgot-password', ['email' => 'KORBAN@example.test'])
        ->assertTooManyRequests()->assertJsonPath('message', 'Terlalu banyak percobaan. Coba lagi dalam 60 menit.');
});

test('a reset link changes the password once and signs out every device', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->create();
    $user->createToken('ponsel');
    $user->createToken('laptop');
    $other->createToken('ponsel');
    $token = Password::createToken($user);

    $this->postJson('/api/reset-password', newPassword($user, $token, ['password_confirmation' => 'beda']))
        ->assertJsonValidationErrors('password');
    $this->postJson('/api/reset-password', newPassword($other, $token))
        ->assertUnprocessable()->assertJsonPath('errors.token.0', INVALID_LINK);
    expect($user->tokens()->count())->toBe(2);

    $this->postJson('/api/reset-password', newPassword($user, $token))->assertOk();
    $user->refresh();
    expect(Hash::check('sandi-baru-1', $user->password))->toBeTrue()
        ->and($user->tokens()->count())->toBe(0)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($other->tokens()->count())->toBe(1)
        ->and(Hash::check('sandi-baru-1', $other->refresh()->password))->toBeFalse();

    $this->postJson('/api/reset-password', newPassword($user, $token))
        ->assertUnprocessable()->assertJsonPath('errors.token.0', INVALID_LINK);
    $this->postJson('/api/login', ['email' => $user->email, 'password' => 'sandi-baru-1'])->assertOk();
});

test('expired reset links and unknown accounts are rejected the same way', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    $this->travel(61)->minutes();

    foreach ([$user, User::factory()->make()] as $account) {
        $this->postJson('/api/reset-password', newPassword($account, $token))
            ->assertUnprocessable()->assertJsonPath('errors', ['token' => [INVALID_LINK]]);
    }
    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

test('registration sends a verification link that confirms the address', function () {
    Mail::fake();
    $this->postJson('/api/register', [
        'name' => 'Anita', 'email' => 'anita@example.test',
        'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
    ])->assertCreated()->assertJsonPath('data.email_verified', false);
    $user = User::sole();
    Mail::assertQueued(VerifyEmailMail::class, fn ($mail) => $mail->hasTo('anita@example.test'));

    $link = verificationApi($user);
    $this->postJson($link)->assertOk();
    $verifiedAt = $user->refresh()->email_verified_at;
    expect($verifiedAt)->not->toBeNull();

    // Membuka tautan dua kali tidak menimbulkan galat atau mengubah waktunya
    $this->travel(5)->minutes();
    $this->postJson($link)->assertOk();
    expect($user->refresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue();
    $this->actingAs($user)->getJson('/api/me')->assertJsonPath('data.email_verified', true);
});

test('a failing mail queue does not block registration', function () {
    Mail::shouldReceive('queue')->andThrow(new RuntimeException('Antrean mati'));

    $this->postJson('/api/register', [
        'name' => 'Anita', 'email' => 'anita@example.test',
        'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
    ])->assertCreated()->assertJsonStructure(['token']);
});

test('altered, expired or mismatched verification links are rejected', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->unverified()->create();
    $link = verificationApi($user);

    $this->postJson(str_replace("/{$user->id}/", "/{$other->id}/", $link))->assertForbidden();
    $this->postJson(Str::before($link, '?'))->assertForbidden();
    $this->postJson(preg_replace('/expires=\d+/', 'expires='.now()->addYear()->timestamp, $link))->assertForbidden();
    $this->postJson('/api/email/verify/999999/abc')->assertForbidden()->assertJsonPath('message', INVALID_LINK);
    $this->travel(25)->hours();
    $this->postJson($link)->assertForbidden();
    $this->travelBack();

    // Alamat yang sudah diganti tidak bisa diverifikasi memakai tautan lama
    $user->update(['email' => 'baru@example.test']);
    $this->postJson($link)->assertForbidden();
    expect(User::whereNotNull('email_verified_at')->count())->toBe(0);
});

test('verification emails can be requested again within limits', function () {
    Mail::fake();
    $this->postJson('/api/email/verification-notification')->assertUnauthorized();

    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->postJson('/api/email/verification-notification')
        ->assertOk()->assertJsonPath('email_verified', false);
    $this->postJson('/api/email/verification-notification')->assertTooManyRequests();
    Mail::assertQueuedCount(1);

    $this->actingAs(User::factory()->create())->postJson('/api/email/verification-notification')
        ->assertOk()->assertJsonPath('email_verified', true);
    Mail::assertQueuedCount(1);
});

test('an unverified customer can still buy tickets', function () {
    $this->mock(MidtransService::class)->shouldReceive('createSnapToken')->once()->andReturn('snap-uji');
    $type = Event::create([
        'title' => 'Konser Uji', 'slug' => 'konser-uji', 'description' => 'Deskripsi', 'venue' => 'Jakarta',
        'start_at' => now()->addMonth(), 'status' => 'published',
    ])->ticketTypes()->create(['name' => 'Reguler', 'price' => 100000, 'quota' => 5]);

    $this->actingAs(User::factory()->unverified()->create())
        ->postJson('/api/checkout', ['items' => [['ticket_type_id' => $type->id, 'qty' => 1]]])
        ->assertCreated();
});

test('account emails link to the website without showing the account name', function (string $type) {
    config(['app.frontend_url' => 'https://tiket.example.test/']);
    $user = User::factory()->unverified()->create(['name' => 'Hadiah di penipu.example', 'email' => 'a+b@example.test']);
    $mail = $type === 'reset' ? new ResetPasswordMail($user, 'token-uji') : new VerifyEmailMail($user);
    $message = Mail::mailer('array')->send($mail)->getSymfonySentMessage()->getOriginalMessage();
    $start = $type === 'reset'
        ? 'https://tiket.example.test/reset-kata-sandi#token=token-uji&email=a%2Bb%40example.test'
        : "https://tiket.example.test/verifikasi-email/{$user->id}/".sha1('a+b@example.test').'?expires=';

    expect($message->getHeaders()->toString())->toContain('To: a+b@example.test')->not->toContain('penipu')
        ->and($message->getTextBody())->toContain($start)->not->toContain('penipu')
        ->and(html_entity_decode($message->getHtmlBody()))->toContain('href="'.$start)->not->toContain('penipu')
        ->and($message->getSubject())->toEndWith(' - TiketEvent')
        ->and($message->getAttachments())->toHaveCount(1);
})->with(['reset', 'verify']);

test('account emails are encrypted in the queue and skipped once outdated', function () {
    $user = User::factory()->unverified()->create();
    $skipped = function (AccountMail $mail): void {
        $job = (new SendQueuedMailable($mail))->withFakeQueueInteractions();
        expect($job->shouldBeEncrypted)->toBeTrue()->and($job->afterCommit)->toBeTrue();
        (new OrderMailDelivery)->handle($job, fn () => $this->fail('Email usang terkirim'));
        $job->assertNotFailed();
    };

    $old = Password::createToken($user);
    $current = Password::createToken($user);
    $skipped(new ResetPasswordMail($user, $old));
    expect((new ResetPasswordMail($user, $current))->isCurrent())->toBeTrue()
        ->and((new VerifyEmailMail($user))->isCurrent())->toBeTrue();

    $user->markEmailAsVerified();
    $skipped(new VerifyEmailMail($user));
});
