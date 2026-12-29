<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $tooMany = function (Request $request, array $headers): JsonResponse {
            $seconds = $headers['Retry-After'];
            $wait = $seconds > 90 ? ceil($seconds / 60).' menit' : $seconds.' detik';

            return response()->json(['message' => "Terlalu banyak percobaan. Coba lagi dalam {$wait}."], 429, $headers);
        };

        $account = function (Request $request): string {
            $email = $request->input('email');

            return is_string($email) ? Str::transliterate(Str::lower($email)) : '';
        };

        // Hanya login yang gagal dihitung, jadi pengguna yang benar tidak ikut terhambat
        RateLimiter::for('login', function (Request $request) use ($tooMany, $account): array {
            $failed = fn (Response $response): bool => $response->getStatusCode() === 422;

            return [
                Limit::perMinute(5)->by($account($request).'|'.$request->ip())->after($failed)->response($tooMany),
                Limit::perMinute(30)->by($request->ip())->after($failed)->response($tooMany),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(20)
            ->by($request->ip())->response($tooMany));

        // Per alamat email juga dibatasi, supaya kotak masuk orang lain tidak bisa dibanjiri
        RateLimiter::for('forgot-password', fn (Request $request): array => [
            Limit::perMinute(5)->by($request->ip())->response($tooMany),
            Limit::perHour(6)->by($account($request))->response($tooMany),
        ]);

        RateLimiter::for('verification-email', fn (Request $request): array => [
            Limit::perMinute(1)->by('menit|'.$request->user()->id)->response($tooMany),
            Limit::perHour(6)->by('jam|'.$request->user()->id)->response($tooMany),
        ]);

        RateLimiter::for('account-link', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->ip())->response($tooMany));

        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->user()?->id ?: $request->ip())->response($tooMany));
    }
}
