<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Akun untuk login saat demo (password: password)
        User::firstOrCreate(['email' => 'admin@tiket.test'], [
            'name' => 'Admin Tiket',
            'password' => 'password', // otomatis di-hash oleh cast 'hashed'
            'role' => 'admin',
        ]);

        User::firstOrCreate(['email' => 'budi@tiket.test'], [
            'name' => 'Budi Customer',
            'password' => 'password',
            'role' => 'customer',
        ]);

        $this->call(ConcertSeeder::class);
    }
}
