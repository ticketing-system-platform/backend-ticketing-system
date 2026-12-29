<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;

abstract class OrderMail extends QueuedMail
{
    public function __construct(public Order $order)
    {
        $this->order = $order->withoutRelations();
        $this->afterCommit();
    }

    abstract public function acceptsStatus(string $status): bool;

    public function isCurrent(): bool
    {
        return $this->acceptsStatus($this->order->status);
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
