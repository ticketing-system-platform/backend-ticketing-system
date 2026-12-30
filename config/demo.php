<?php

// Mode demo untuk situs portofolio. Pengunjung boleh masuk memakai akun di bawah,
// tetapi tidak bisa merusak data. Biarkan mati di komputer pengembangan.
return [
    'enabled' => (bool) env('DEMO_MODE', false),

    // Akun hasil DatabaseSeeder yang dipakai bersama oleh semua pengunjung
    'accounts' => ['admin@tiket.test', 'budi@tiket.test'],

    // Batas pesanan belum dibayar. Lebih longgar dari akun biasa karena akunnya dipakai bersama.
    'max_pending_orders' => 20,

    // Pesanan lunas terbaru yang tidak ikut dihapus demo:cleanup, supaya dashboard tidak kosong
    'kept_orders' => 10,
];
