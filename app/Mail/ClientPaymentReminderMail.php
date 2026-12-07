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

class ClientPaymentReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $preheader;

    public readonly string $dueShortSubject;

    public readonly string $dueLongSentence;

    public readonly string $dueSummaryBox;

    public readonly string $overdueShortSubject;

    public readonly string $paymentLabel;

    public readonly string $forLabel;

    public readonly string $resolvedClientBusinessName;

    public readonly ?string $invoiceSentDate;

    public function __construct(
        public readonly Workspace $workspace,
        public readonly string $reminderType,
        public readonly string $clientName,
        public readonly string $purchaseTitle,
        public readonly string $formattedAmount,
        public readonly CarbonImmutable $dueDate,
        public readonly string $stage = 'd-3',
        public readonly int $daysOverdue = 0,
        public readonly bool $isSecondOverdue = false,
        public readonly ?string $periodFormatted = null,
        public readonly ?string $emailLogId = null,
        public readonly ?string $invoiceNumber = null,
        public readonly string $chargeKind = Charge::KIND_RECURRING,
        public readonly string $clientBusinessName = '',
        public readonly ?CarbonImmutable $invoiceSentAt = null,
        public readonly ?string $attachedInvoiceNumber = null,
        public readonly ?string $pdfBytes = null,
        public readonly ?Charge $charge = null,
    ) {
        $localizedDue = $dueDate->toMutable();
        $localizedDue->locale(app()->getLocale());
        $this->dueShortSubject = $localizedDue->isoFormat('ddd, MMM D');
        $this->overdueShortSubject = $localizedDue->isoFormat('MMM D');
        $this->dueLongSentence = $localizedDue->isoFormat('dddd, MMMM D');
        $this->dueSummaryBox = $localizedDue->isoFormat('ddd, MMM D, YYYY');

        $this->preheader = match ($this->stage) {
            'd-3' => "{$this->workspace->name} · {$this->purchaseTitle}",
            'd0' => "{$this->workspace->name} · ".__('due today'),
            default => "{$this->workspace->name} · ".trans_choice(':count day overdue|:count days overdue', max(1, $this->daysOverdue), ['count' => max(1, $this->daysOverdue)]),
        };

        $this->paymentLabel = match ($this->chargeKind) {
            Charge::KIND_DEPOSIT => __('Deposit for :title', ['title' => $this->purchaseTitle]),
            Charge::KIND_BALANCE => __('Balance for :title, now that the work is delivered', ['title' => $this->purchaseTitle]),
            Charge::KIND_FULL => __('Payment for :title', ['title' => $this->purchaseTitle]),
            default => $this->purchaseTitle,
        };

        $this->forLabel = match ($this->chargeKind) {
            Charge::KIND_DEPOSIT => "{$this->purchaseTitle} · ".__('Deposit'),
            Charge::KIND_BALANCE => "{$this->purchaseTitle} · ".__('Balance'),
            default => $this->periodFormatted ? "{$this->purchaseTitle} · {$this->periodFormatted}" : $this->purchaseTitle,
        };

        $this->resolvedClientBusinessName = $this->clientBusinessName !== '' ? $this->clientBusinessName : $this->clientName;

        if ($this->invoiceSentAt !== null) {
            $localizedSent = $this->invoiceSentAt->timezone($this->workspace->timezone)->toMutable();
            $localizedSent->locale(app()->getLocale());
            $this->invoiceSentDate = $localizedSent->isoFormat('D MMM');
        } else {
            $this->invoiceSentDate = null;
        }
    }

    public function envelope(): Envelope
    {
        $fromAddress = (string) config('mail.from.address', 'hello@example.com');
        $replyAddress = $this->workspace->contact_email
            ?: $this->workspace->users()->wherePivot('role', 'owner')->value('email');
        $replyTo = is_string($replyAddress) && $replyAddress !== ''
            ? [new Address($replyAddress, $this->workspace->name)]
            : [];

        $subject = match (true) {
            $this->stage === 'd-3' => __('Upcoming payment: :amount due :date', [
                'amount' => $this->formattedAmount,
                'date' => $this->dueShortSubject,
            ]),
            $this->stage === 'd0' => __('Payment due today: :amount for :title', [
                'amount' => $this->formattedAmount,
                'title' => $this->purchaseTitle,
            ]),
            $this->isSecondOverdue => __('Second reminder: :amount was due :date', [
                'amount' => $this->formattedAmount,
                'date' => $this->overdueShortSubject,
            ]),
            default => __('Payment reminder: :amount was due :date', [
                'amount' => $this->formattedAmount,
                'date' => $this->overdueShortSubject,
            ]),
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
            text: 'mail.client-payment-reminder-text',
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->pdfBytes === null || $this->attachedInvoiceNumber === null || $this->attachedInvoiceNumber === '') {
            return [];
        }

        $safeNumber = preg_replace('/[^A-Za-z0-9\-_.]/', '-', $this->attachedInvoiceNumber) ?: 'invoice';

        return [
            Attachment::fromData(fn (): string => $this->pdfBytes, $safeNumber.'.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
