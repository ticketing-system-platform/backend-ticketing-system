<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

class OrderExpiredMail extends OrderMail
{
    public function acceptsStatus(string $status): bool
    {
        return in_array($status, ['expired', 'failed'], true);
    }

    public function envelope(): Envelope
    {
        $label = $this->order->status === 'expired' ? 'Kedaluwarsa' : 'Gagal';

        return new Envelope(subject: "Order {$label} - {$this->order->order_code}");
    }
}
