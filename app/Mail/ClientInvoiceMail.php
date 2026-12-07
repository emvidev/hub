<?php

namespace App\Mail;

use App\Models\Charge;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClientInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $preheader;

    public readonly string $dueSummaryBox;

    public readonly string $forLabel;

    public readonly string $introLabel;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $clientName,
        public readonly string $clientBusinessName,
        public readonly string $purchaseTitle,
        public readonly string $formattedAmount,
        public readonly ?CarbonImmutable $dueDate = null,
        public readonly ?string $periodFormatted = null,
        public readonly ?string $emailLogId = null,
        public readonly ?string $invoiceNumber = null,
        public readonly string $chargeKind = Charge::KIND_RECURRING,
        public readonly ?string $attachmentPath = null,
        public readonly ?string $attachmentName = null,
        public readonly ?string $pdfBytes = null,
        public readonly ?Charge $charge = null,
    ) {
        if ($dueDate !== null) {
            $localizedDue = $dueDate->toMutable();
            $localizedDue->locale(app()->getLocale());
            $this->dueSummaryBox = $localizedDue->isoFormat('ddd, MMM D, YYYY');
        } else {
            $this->dueSummaryBox = __('Due on delivery');
        }

        $this->forLabel = match ($this->chargeKind) {
            Charge::KIND_DEPOSIT => "{$this->purchaseTitle} · ".__('Deposit'),
            Charge::KIND_BALANCE => "{$this->purchaseTitle} · ".__('Balance'),
            default => $this->periodFormatted ? "{$this->purchaseTitle} · {$this->periodFormatted}" : $this->purchaseTitle,
        };

        $kindText = match ($this->chargeKind) {
            Charge::KIND_DEPOSIT => __('Deposit'),
            Charge::KIND_BALANCE => __('Balance'),
            default => __('Payment'),
        };
        $this->introLabel = "{$this->purchaseTitle} · {$kindText}";
        $this->preheader = "{$this->workspace->name} · {$this->formattedAmount}";
    }

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('mail.from.address', 'hello@example.com');
        $replyAddress = $this->workspace->contact_email
            ?: $this->workspace->users()->wherePivot('role', 'owner')->value('email');
        $replyTo = is_string($replyAddress) && $replyAddress !== ''
            ? [new Address($replyAddress, $this->workspace->name)]
            : [];

        $subject = is_string($this->invoiceNumber) && $this->invoiceNumber !== ''
            ? __('Invoice :number from :business', ['number' => $this->invoiceNumber, 'business' => $this->workspace->name])
            : __('Invoice from :business', ['business' => $this->workspace->name]);

        return new Envelope(
            from: new Address($fromAddress, $this->workspace->name),
            replyTo: $replyTo,
            subject: $subject,
            tags: ['client_invoice'],
            metadata: $this->emailLogId !== null ? ['email_log_id' => $this->emailLogId] : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.client-invoice',
            text: 'mail.client-invoice-text',
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->pdfBytes !== null) {
            return [
                Attachment::fromData(fn (): string => $this->pdfBytes, $this->attachmentName ?: 'invoice.pdf')
                    ->withMime('application/pdf'),
            ];
        }

        if ($this->attachmentPath === null || ! is_file($this->attachmentPath)) {
            return [];
        }

        return [
            Attachment::fromPath($this->attachmentPath)
                ->as($this->attachmentName ?: 'invoice.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
