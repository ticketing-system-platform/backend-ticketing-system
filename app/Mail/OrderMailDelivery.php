<?php

namespace App\Mail;

use Closure;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Dipakai semua QueuedMail, karena email pesanan dan email akun berbagi batas SMTP yang sama.
 */
class OrderMailDelivery
{
    private const SLOT = 'order-mail:smtp-slot';

    public function handle(SendQueuedMailable $job, Closure $next): void
    {
        $mail = $job->mailable;
        $context = [
            'type' => class_basename($mail),
            'attempt' => $job->attempts(),
            'age_seconds' => max(0, time() - ($job->job?->payload()['createdAt'] ?? time())),
        ];

        if (! $mail->isCurrent()) {
            Log::warning('order_mail.stale', $context);

            return;
        }

        $mailer = $mail->mailer ?: config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");
        $fallbacks = config("mail.mailers.{$mailer}.mailers", []);
        if ($transport === 'log' || in_array('log', $fallbacks, true)) {
            $job->fail(new RuntimeException('Gunakan pengirim email yang tidak mencatat isi email ke log.'));

            return;
        }

        $interval = max(1, config('mail.order_interval_seconds'));
        $smtp = $transport === 'smtp' || in_array('smtp', $fallbacks, true);
        // Cadangkan giliran selama unggahan, termasuk jika worker lain sedang aktif.
        if ($smtp && ! Cache::add(self::SLOT, 1, $job->timeout + $interval)) {
            $job->release($interval);

            return;
        }

        try {
            $next($job);
        } catch (TransportExceptionInterface $error) {
            $code = (int) $error->getCode();
            $context['smtp_code'] = $code;
            $rateLimited = preg_match('/too many (emails|messages)|rate limit|throttl/i', $error->getMessage());

            if ($code >= 500 && $code < 600 && ! $rateLimited) {
                $job->fail(new RuntimeException("SMTP menolak email secara permanen ($code)."));

                return;
            }

            Log::warning('order_mail.retry', $context);
            throw new RuntimeException("Gangguan sementara SMTP ($code).");
        } finally {
            // Mulai jeda sesudah respons SMTP. Kesalahan cache seusai pengiriman
            // tidak boleh memicu pengiriman ulang email yang sudah diterima.
            if ($smtp && ! rescue(fn () => Cache::put(self::SLOT, 1, $interval), false, false)) {
                Log::warning('order_mail.cooldown_unavailable', $context);
            }
        }

        Log::info('order_mail.sent', $context);
    }
}
