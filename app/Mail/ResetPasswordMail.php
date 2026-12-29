<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use SensitiveParameter;

class ResetPasswordMail extends AccountMail
{
    public function __construct(User $user, #[SensitiveParameter] public string $token)
    {
        parent::__construct($user);
    }

    public function isCurrent(): bool
    {
        return Password::tokenExists($this->user, $this->token);
    }

    public function link(): string
    {
        // Bagian setelah # tidak pernah dikirim browser ke server, jadi token tidak masuk log
        return $this->frontend('/reset-kata-sandi#').http_build_query([
            'token' => $this->token,
            'email' => $this->user->email,
        ]);
    }

    protected function copy(): array
    {
        return [
            'title' => 'Atur ulang kata sandi',
            'intro' => 'Kami menerima permintaan untuk mengganti kata sandi akun TiketEvent dengan alamat email ini.',
            'actionLabel' => 'Buat kata sandi baru',
            'note' => 'Tautan ini berlaku '.config('auth.passwords.users.expire').' menit dan hanya bisa dipakai sekali. '
                .'Jika Anda tidak memintanya, abaikan email ini. Kata sandi Anda tidak berubah.',
        ];
    }
}
