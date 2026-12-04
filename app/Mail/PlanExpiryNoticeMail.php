<?php

namespace App\Mail;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PlanExpiryNoticeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $kind,
        public readonly string $expiryDateFormatted,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->kind === 'expiring_7d'
            ? __('Your Pro plan ends on :date', ['date' => $this->expiryDateFormatted])
            : __('Your Hub workspace is now on the Free plan');

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.plan-expiry-notice-text',
        );
    }
}
