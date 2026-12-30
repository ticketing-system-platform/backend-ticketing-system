<?php

use App\Services\SampleOrderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Setiap menit: batalkan order pending yang sudah lewat batas waktu bayar.
// Jalankan saat development dengan: php artisan schedule:work
Schedule::command('orders:expire')->everyMinute();

// Hanya bekerja jika DEMO_MODE=true
Schedule::command('demo:cleanup')->dailyAt('03:00');

// Tanggal pesanan contoh ikut maju. Baru berjalan setelah demo:orders pernah dijalankan sendiri.
Schedule::command('demo:orders')->dailyAt('03:10')
    ->when(fn (SampleOrderService $samples) => $samples->exists());
