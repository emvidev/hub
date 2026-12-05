<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class ResendLimitWarningMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $kind,
        public readonly int $count,
        public readonly int $limit,
        public readonly ?int $actualMonthSent = null,
    ) {}

    public function headers(): Headers
    {
        return new Headers(
            text: ['X-Hub-Resend-Warning' => '1'],
        );
    }

    public function envelope(): Envelope
    {
        $subject = $this->kind === 'daily'
            ? __('[Hub] Resend daily email warning (:sent of :limit)', ['sent' => $this->count, 'limit' => $this->limit])
            : __('[Hub] Resend monthly email projection warning (:projected of :limit)', ['projected' => $this->count, 'limit' => $this->limit]);

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.resend-limit-warning-text',
        );
    }
}
