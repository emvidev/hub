<?php

namespace App\Mail;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UpgradeRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{clients: int, catalog_items: int, active_purchases: int, hub_invoices_this_month: int}  $usage
     */
    public function __construct(
        public readonly Workspace $workspace,
        public readonly User $requester,
        public readonly array $usage,
        public readonly string $requestedAtDate,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Upgrade to Pro request — :workspace', ['workspace' => $this->workspace->name]),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.upgrade-request-text',
        );
    }
}
