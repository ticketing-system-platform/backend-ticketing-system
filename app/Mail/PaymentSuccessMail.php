<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;

class PaymentSuccessMail extends OrderMail
{
    public function acceptsStatus(string $status): bool
    {
        return $status === 'paid';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Pembayaran Berhasil - {$this->order->order_code}");
    }
}
