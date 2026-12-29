<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Nama akun sengaja tidak ditampilkan. Siapa pun bisa mendaftar memakai alamat orang lain
 * dan mengisi nama dengan teks penipuan. Karena itu penerima juga hanya berisi alamat.
 */
abstract class AccountMail extends QueuedMail
{
    public function __construct(public User $user)
    {
        $this->user = $user->withoutRelations();
        $this->to($user->email)->afterCommit();
    }

    /** @return array{title: string, intro: string, actionLabel: string, note: string} */
    abstract protected function copy(): array;

    abstract public function link(): string;

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->copy()['title'].' - TiketEvent');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.account',
            text: 'mail.account-text',
            with: [...$this->copy(), 'actionUrl' => $this->link()],
        );
    }

    protected function frontend(string $path): string
    {
        return rtrim(config('app.frontend_url'), '/').$path;
    }
}
