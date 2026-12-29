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
        $tooMany = fn (Request $request, array $headers): JsonResponse => response()->json([
            'message' => "Terlalu banyak percobaan. Coba lagi dalam {$headers['Retry-After']} detik.",
        ], 429, $headers);

        // Hanya login yang gagal dihitung, jadi pengguna yang benar tidak ikut terhambat
        RateLimiter::for('login', function (Request $request) use ($tooMany): array {
            $failed = fn (Response $response): bool => $response->getStatusCode() === 422;
            $email = $request->input('email');
            $account = is_string($email) ? Str::transliterate(Str::lower($email)) : '';

            return [
                Limit::perMinute(5)->by($account.'|'.$request->ip())->after($failed)->response($tooMany),
                Limit::perMinute(30)->by($request->ip())->after($failed)->response($tooMany),
            ];
        });

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(20)
            ->by($request->ip())->response($tooMany));

        RateLimiter::for('checkout', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->user()?->id ?: $request->ip())->response($tooMany));
    }
}
