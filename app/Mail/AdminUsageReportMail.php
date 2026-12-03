<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminUsageReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, int>  $stats
     */
    public function __construct(
        public readonly array $stats,
        public readonly string $dateLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Hub weekly usage report — :date', ['date' => $this->dateLabel]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.admin-usage-report',
            text: 'mail.admin-usage-report-text',
        );
    }
}
