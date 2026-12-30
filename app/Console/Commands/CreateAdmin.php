<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;

/**
 * Buat akun admin pribadi lewat terminal. Diperlukan saat mode demo aktif,
 * karena akun admin bawaan hanya bisa melihat.
 * Password diketik tersembunyi, jadi tidak tersimpan di riwayat terminal.
 *
 * Contoh: php artisan user:admin nama@email.com
 */
#[Signature('user:admin {email : Email akun admin} {name=Admin : Nama yang ditampilkan}')]
#[Description('Buat akun admin, atau jadikan akun yang sudah ada sebagai admin')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');

        if (validator(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Format email tidak valid.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if ($user?->isAdmin()) {
            $this->error("Akun ini sudah menjadi admin. Ganti password-nya dengan: php artisan user:password {$email}");

            return self::FAILURE;
        }

        if ($user && ! confirm("{$email} sudah terdaftar sebagai customer. Jadikan admin dan ganti password-nya?", default: false)) {
            return self::FAILURE;
        }

        $password = password(
            label: "Password untuk {$email}",
            required: true,
            validate: fn (string $value) => strlen($value) < 8 ? 'Minimal 8 karakter.' : null,
        );

        DB::transaction(function () use ($user, $email, $password): void {
            $user ??= new User(['name' => $this->argument('name'), 'email' => $email]);
            $user->forceFill([
                'password' => $password, // otomatis di-hash oleh cast 'hashed'
                'role' => 'admin',
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            // Siapa pun yang masuk sebelum akun ini menjadi admin harus login ulang
            $user->tokens()->delete();
        });

        $this->info("Akun admin {$email} siap dipakai.");

        return self::SUCCESS;
    }
}
