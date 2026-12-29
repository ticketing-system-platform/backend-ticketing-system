<?php

namespace App\Mail;

use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Perilaku antrean yang sama untuk email pesanan dan email akun:
 * isi antrean terenkripsi, dicoba ulang, dan bergiliran memakai SMTP.
 */
abstract class QueuedMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public int $maxExceptions = 3;

    public int $timeout = 55;

    public bool $deleteWhenMissingModels = true;

    /**
     * Diperiksa saat giliran kirim tiba. Email yang sudah tidak berlaku dilewati.
     */
    abstract public function isCurrent(): bool;

    /**
     * Menunggu giliran SMTP tidak menghabiskan jatah kegagalan pengiriman.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    /** @return list<OrderMailDelivery> */
    public function middleware(): array
    {
        return [new OrderMailDelivery];
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('order_mail.failed', ['type' => class_basename($this), 'error' => get_debug_type($exception)]);
    }
}
