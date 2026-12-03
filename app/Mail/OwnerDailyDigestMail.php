<?php

namespace App\Mail;

use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class OwnerDailyDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{
     *   overdue: Collection<int, Charge>,
     *   due_today: Collection<int, Charge>,
     *   due_soon: Collection<int, Charge>,
     *   deadlines: Collection<int, Purchase>,
     *   generated_yesterday: Collection<int, Charge>,
     *   bounced_clients: Collection<int, Client>,
     *   failed_emails: Collection<int, EmailLog>,
     * }  $sections
     */
    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $localDate,
        public readonly array $sections,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                (string) config('mail.from.address', 'hello@example.com'),
                (string) config('mail.from.name', config('app.name')),
            ),
            subject: __(':workspace daily summary — :date', [
                'workspace' => $this->workspace->name,
                'date' => $this->localDate,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.owner-daily-digest',
        );
    }
}
