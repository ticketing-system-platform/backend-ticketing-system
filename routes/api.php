<?php

use App\Http\Controllers\AccountEmailController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\MyTicketController;
use App\Http\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

/*
| Semua route di file ini otomatis berawalan /api
*/

// ---------- Publik (tanpa login) ----------
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{slug}', [EventController::class, 'show']);

// Halaman login menampilkan tombol akun demo hanya jika mode ini aktif
Route::get('/demo', fn () => ['data' => ['enabled' => config('demo.enabled')]]);

// Batas percobaan diatur di AppServiceProvider
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [AccountEmailController::class, 'forgot'])->middleware('throttle:forgot-password');
Route::post('/reset-password', [AccountEmailController::class, 'reset'])->middleware('throttle:account-link');

// Tanpa login supaya tautan bisa dibuka di perangkat lain, keamanannya lewat tanda tangan URL
Route::post('/email/verify/{id}/{hash}', [AccountEmailController::class, 'verify'])
    ->whereNumber('id')->middleware('throttle:account-link')->name('verification.verify');

// Webhook Midtrans: dipanggil server Midtrans, keamanannya lewat signature_key
Route::post('/midtrans/notification', MidtransNotificationController::class);

// ---------- Wajib login (token Sanctum) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/me', [AuthController::class, 'updateProfile']);
    Route::post('/email/verification-notification', [AccountEmailController::class, 'resend'])
        ->middleware('throttle:verification-email');

    // Customer
    Route::post('/checkout', CheckoutController::class)->middleware('throttle:checkout');
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/my-tickets', MyTicketController::class);

    // Admin: prefix /api/admin + wajib role admin. Akun demo hanya bisa melihat.
    Route::middleware(['role:admin', 'demo.readonly'])->prefix('admin')->group(function () {
        Route::apiResource('events', Admin\EventController::class);
        Route::apiResource('ticket-types', Admin\TicketTypeController::class);
        Route::get('orders', [Admin\OrderController::class, 'index']);
        // Boleh dicoba akun demo, karena controller-nya tidak menyimpan hasil scan akun itu
        Route::post('checkin', Admin\CheckinController::class)->withoutMiddleware('demo.readonly');
        Route::get('stats', Admin\StatsController::class);
    });
});
