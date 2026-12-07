<?php

namespace App\Jobs;

use App\Mail\ClientInvoiceMail;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use App\Services\InvoicePdfRenderer;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendHubInvoiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $emailLogId,
        public readonly string $invoiceId,
    ) {}

    public function handle(
        CurrentWorkspace $currentWorkspace,
        InvoicePdfRenderer $pdfRenderer,
        ActivityLogger $activities,
    ): void {
        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log === null || $log->status !== 'queued') {
            return;
        }

        $invoice = Invoice::withoutGlobalScope('workspace')
            ->with([
                'workspace',
                'charge' => fn ($query) => $query->withoutGlobalScope('workspace'),
                'charge.purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
                'charge.purchase.client' => fn ($query) => $query->withoutGlobalScope('workspace'),
            ])
            ->find($this->invoiceId);

        if ($invoice === null || $invoice->isVoid() || $invoice->charge === null) {
            $log->update(['status' => 'skipped']);

            return;
        }

        $workspace = $invoice->workspace;
        $charge = $invoice->charge;
        $purchase = $charge->purchase;
        $client = $purchase->client;
        $currentWorkspace->set($workspace);

        try {
            $period = null;
            if ($charge->period_start !== null && $charge->period_end !== null) {
                $startDate = CarbonImmutable::parse($charge->period_start, $workspace->timezone)->toMutable();
                $startDate->locale(app()->getLocale());
                $endDate = CarbonImmutable::parse($charge->period_end, $workspace->timezone)->toMutable();
                $endDate->locale(app()->getLocale());
                $period = "{$startDate->isoFormat('MMM D')} – {$endDate->isoFormat('MMM D, YYYY')}";
            }

            $dueDate = $charge->due_date !== null
                ? CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay()
                : null;
            $formattedAmount = Currency::format($charge->amount_minor, $charge->currency);
            $pdfBytes = $pdfRenderer->render($invoice);
            $safeNumber = preg_replace('/[^A-Za-z0-9\-_.]/', '-', $invoice->number) ?: 'invoice';

            Mail::to($log->recipient_email)->send(new ClientInvoiceMail(
                workspace: $workspace,
                clientName: $client->greetingName(),
                clientBusinessName: $client->displayName(),
                purchaseTitle: $purchase->title,
                formattedAmount: $formattedAmount,
                dueDate: $dueDate,
                periodFormatted: $period,
                emailLogId: $log->id,
                invoiceNumber: $invoice->number,
                chargeKind: $charge->kind,
                attachmentName: $log->attachment_name ?: $safeNumber.'.pdf',
                pdfBytes: $pdfBytes,
                charge: $charge,
            ));

            $sentAt = now();
            $log->update([
                'status' => 'sent',
                'sent_at' => $sentAt,
            ]);
            $invoice->update(['sent_at' => $sentAt]);
            $charge->forceFill(['invoice_sent_at' => $sentAt])->save();

            $recipientLabel = $client->contact_name ?: $log->recipient_email;
            $activities->log($workspace, $purchase, 'invoice.sent', properties: [
                'invoice_id' => $invoice->id,
                'charge_id' => $charge->id,
                'client_id' => $client->id,
                'number' => $invoice->number,
                'recipient' => $recipientLabel,
            ]);
        } finally {
            $currentWorkspace->clear();
        }
    }

    public function failed(Throwable $exception): void
    {
        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log !== null) {
            $log->update([
                'status' => 'failed',
                'failure_reason' => Str::limit($exception->getMessage(), 500),
            ]);
        }
    }
}
