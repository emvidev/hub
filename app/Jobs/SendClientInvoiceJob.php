<?php

namespace App\Jobs;

use App\Mail\ClientInvoiceMail;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class SendClientInvoiceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $emailLogId,
        public readonly string $storageRelativePath,
    ) {}

    public function handle(CurrentWorkspace $currentWorkspace, ActivityLogger $activities): void
    {
        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log === null || $log->status !== 'queued') {
            return;
        }

        $charge = Charge::withoutGlobalScope('workspace')
            ->with([
                'workspace',
                'purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
                'purchase.client' => fn ($query) => $query->withoutGlobalScope('workspace'),
            ])
            ->find($log->charge_id);

        if ($charge === null) {
            Storage::disk('local')->delete($this->storageRelativePath);
            $log->update(['status' => 'skipped']);

            return;
        }

        $workspace = $charge->workspace;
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
            $fullPath = Storage::disk('local')->path($this->storageRelativePath);

            Mail::to($log->recipient_email)->send(new ClientInvoiceMail(
                workspace: $workspace,
                clientName: $client->greetingName(),
                clientBusinessName: $client->displayName(),
                purchaseTitle: $purchase->title,
                formattedAmount: $formattedAmount,
                dueDate: $dueDate,
                periodFormatted: $period,
                emailLogId: $log->id,
                invoiceNumber: $charge->invoice_number,
                chargeKind: $charge->kind,
                attachmentPath: $fullPath,
                attachmentName: $log->attachment_name,
                charge: $charge,
            ));

            Storage::disk('local')->delete($this->storageRelativePath);

            $sentAt = now();
            $log->update([
                'status' => 'sent',
                'sent_at' => $sentAt,
            ]);
            $charge->update(['invoice_sent_at' => $sentAt]);

            $recipientLabel = $client->contact_name ?: $log->recipient_email;
            $activities->log($workspace, $purchase, 'invoice.sent', properties: [
                'charge_id' => $charge->id,
                'client_id' => $client->id,
                'attachment_name' => $log->attachment_name,
                'recipient' => $recipientLabel,
                'message' => __('Invoice :file sent to :recipient', [
                    'file' => $log->attachment_name ?: 'invoice.pdf',
                    'recipient' => $recipientLabel,
                ]),
            ]);
        } finally {
            $currentWorkspace->clear();
        }
    }

    public function failed(Throwable $exception): void
    {
        Storage::disk('local')->delete($this->storageRelativePath);

        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log !== null) {
            $log->update([
                'status' => 'failed',
                'failure_reason' => Str::limit($exception->getMessage(), 500),
            ]);
        }
    }
}
