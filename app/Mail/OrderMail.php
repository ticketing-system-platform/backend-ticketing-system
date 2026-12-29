<?php

namespace App\Mail;

use App\Models\Order;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

abstract class OrderMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public int $maxExceptions = 3;

    public int $timeout = 55;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Order $order)
    {
        $this->order = $order->withoutRelations();
        $this->afterCommit();
    }

    abstract public function acceptsStatus(string $status): bool;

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

    public function content(): Content
    {
        $paid = $this->order->status === 'paid' && $this instanceof PaymentSuccessMail;
        $this->order->loadMissing('user', 'items.ticketType.event');
        if ($paid) {
            $this->order->loadMissing('items.tickets');
        }

        $shows = $this->order->items->groupBy('ticketType.event_id')->map(function ($items) {
            $event = $items->first()->ticketType->event;
            $start = $event->start_at->copy()->timezone('Asia/Jakarta')->locale('id');

            return [
                'event' => $event,
                'date' => $start->translatedFormat('l, j F Y'),
                'time' => $start->format('H.i').' WIB',
                'items' => $items,
            ];
        });

        return new Content(
            view: 'mail.order',
            text: 'mail.order-text',
            with: [
                'shows' => $shows,
                'paid' => $paid,
                'expired' => $this->order->status === 'expired',
                'actionUrl' => rtrim(config('app.frontend_url'), '/').($paid ? '/my-tickets' : '/#konser'),
                'actionLabel' => $paid ? 'Lihat Tiket Saya' : 'Lihat jadwal konser',
                'transactionId' => $paid ? $this->order->payments()
                    ->whereIn('transaction_status', ['settlement', 'capture'])
                    ->latest('id')->value('transaction_id') : null,
            ],
        );
    }
}
