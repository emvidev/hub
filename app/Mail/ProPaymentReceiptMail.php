<?php

namespace App\Mail;

use App\Models\PlanPayment;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProPaymentReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $paidDateFormatted;

    public string $proUntilFormatted;

    public string $amountFormatted;

    public string $channelLabel;

    public function __construct(
        public readonly PlanPayment $payment,
        public readonly Workspace $workspace,
    ) {
        $tz = $workspace->timezone ?: 'UTC';
        $paidAt = $payment->paid_at !== null
            ? CarbonImmutable::parse($payment->paid_at)->timezone($tz)
            : CarbonImmutable::now($tz);
        $proUntil = $payment->pro_until !== null
            ? CarbonImmutable::parse($payment->pro_until)->timezone($tz)
            : CarbonImmutable::now($tz);

        $this->paidDateFormatted = $paidAt->format('M j, Y H:i');
        $this->proUntilFormatted = $proUntil->format('M j, Y');
        $this->amountFormatted = 'IDR '.number_format($payment->amount_idr, 0, ',', '.');
        $this->channelLabel = $payment->payment_channel ?: 'DOKU';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your Hub Pro payment receipt'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.pro-payment-receipt',
            text: 'mail.pro-payment-receipt-text',
        );
    }
}
