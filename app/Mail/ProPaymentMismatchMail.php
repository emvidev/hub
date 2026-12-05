<?php

namespace App\Mail;

use App\Models\PlanPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProPaymentMismatchMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly PlanPayment $payment,
        public readonly int $receivedAmountIdr,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('[Hub] DOKU amount mismatch for :order', ['order' => $this->payment->order_number]));
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.pro-payment-mismatch-text',
        );
    }
}
