<?php

namespace App\Mail;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class VerifyEmailMail extends AccountMail
{
    public function isCurrent(): bool
    {
        return ! $this->user->hasVerifiedEmail();
    }

    public function link(): string
    {
        // Tanda tangan dibuat tanpa nama domain, karena halaman frontend yang memanggil API
        $path = URL::temporarySignedRoute('verification.verify', now()->addDay(), [
            'id' => $this->user->getKey(),
            'hash' => sha1($this->user->getEmailForVerification()),
        ], absolute: false);

        return $this->frontend('/verifikasi-email'.Str::after($path, '/api/email/verify'));
    }

    protected function copy(): array
    {
        return [
            'title' => 'Verifikasi email Anda',
            'intro' => 'Pastikan alamat email ini benar, karena konfirmasi pembayaran dan e-tiket dikirim ke sini.',
            'actionLabel' => 'Verifikasi email',
            'note' => 'Tautan ini berlaku 24 jam. Jika Anda tidak mendaftar di TiketEvent, abaikan email ini.',
        ];
    }
}
