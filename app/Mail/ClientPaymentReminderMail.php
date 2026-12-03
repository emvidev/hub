<?php

namespace App\Mail;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClientPaymentReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $reminderType,
        public readonly string $clientName,
        public readonly string $purchaseTitle,
        public readonly string $formattedAmount,
        public readonly string $dueDateFormatted,
        public readonly ?string $periodFormatted = null,
        public readonly ?string $emailLogId = null,
    ) {}

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('mail.from.address', 'hello@example.com');
        $replyTo = $this->workspace->contact_email
            ? [new Address($this->workspace->contact_email, $this->workspace->name)]
            : [];

        $subject = match ($this->reminderType) {
            'client_due_soon' => __('Upcoming payment reminder: :title', ['title' => $this->purchaseTitle]),
            'client_due_today' => __('Payment due today: :title', ['title' => $this->purchaseTitle]),
            default => __('Overdue payment reminder: :title', ['title' => $this->purchaseTitle]),
        };

        return new Envelope(
            from: new Address($fromAddress, $this->workspace->name),
            replyTo: $replyTo,
            subject: $subject,
            tags: [$this->reminderType],
            metadata: $this->emailLogId !== null ? ['email_log_id' => $this->emailLogId] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.client-payment-reminder',
        );
    }
}
