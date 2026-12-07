<?php

namespace App\Jobs;

use App\Actions\IssueInvoice;
use App\Mail\ClientPaymentReminderMail;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use App\Services\InvoicePdfRenderer;
use App\Services\ReminderPlanner;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendClientReminderJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $emailLogId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(
        ReminderPlanner $planner,
        ActivityLogger $activities,
        CurrentWorkspace $currentWorkspace,
        IssueInvoice $issueInvoice,
        InvoicePdfRenderer $pdfRenderer,
    ): void {
        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log === null || $log->status !== 'queued' || $log->charge_id === null) {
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
            $log->update(['status' => 'skipped']);

            return;
        }

        $workspace = $charge->workspace;
        $currentWorkspace->set($workspace);

        try {
            if (! $planner->isEligible($charge)) {
                $log->update(['status' => 'skipped']);

                return;
            }

            $sentOverdueCount = 0;
            if ($log->type === 'client_overdue') {
                $sentOverdueCount = EmailLog::withoutGlobalScope('workspace')
                    ->where('charge_id', $charge->id)
                    ->where('type', 'client_overdue')
                    ->where('status', 'sent')
                    ->count();

                if ($sentOverdueCount >= 2) {
                    $log->update(['status' => 'skipped']);

                    return;
                }
            }

            $purchase = $charge->purchase;
            $client = $purchase->client;
            $period = null;

            if ($charge->period_start !== null && $charge->period_end !== null) {
                $startDate = CarbonImmutable::parse($charge->period_start, $workspace->timezone)->toMutable();
                $startDate->locale(app()->getLocale());
                $endDate = CarbonImmutable::parse($charge->period_end, $workspace->timezone)->toMutable();
                $endDate->locale(app()->getLocale());
                $period = "{$startDate->isoFormat('MMM D')} – {$endDate->isoFormat('MMM D, YYYY')}";
            }

            $dueDate = CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay();
            $daysOverdue = max(0, (int) $dueDate->diffInDays($workspace->today(), false));
            $stage = match (true) {
                str_ends_with($log->dedupe_key, ':d-3') => 'd-3',
                str_ends_with($log->dedupe_key, ':d0') => 'd0',
                str_ends_with($log->dedupe_key, ':o10') => 'o10',
                default => 'o3',
            };
            $formattedAmount = Currency::format($charge->amount_minor, $charge->currency);

            $hasEarlierClientReminder = EmailLog::withoutGlobalScope('workspace')
                ->where('charge_id', $charge->id)
                ->whereIn('type', ['client_due_soon', 'client_due_today', 'client_overdue'])
                ->whereIn('status', ['sent', 'delivered'])
                ->exists();
            $isFirstClientEmail = ! $hasEarlierClientReminder;
            $invoiceToAttach = null;
            $attachedInvoiceNumber = null;
            $pdfBytes = null;

            $existingUnsentInvoice = Invoice::withoutGlobalScope('workspace')
                ->where('charge_id', $charge->id)
                ->where('status', Invoice::STATUS_ISSUED)
                ->whereNull('sent_at')
                ->first();

            if ($existingUnsentInvoice !== null) {
                $invoiceToAttach = $existingUnsentInvoice;
            } elseif ($isFirstClientEmail) {
                try {
                    $invoiceSettings = InvoiceSettings::forWorkspace($workspace);
                    if ($issueInvoice->canIssue($charge, $invoiceSettings, manual: false)) {
                        $invoiceToAttach = $issueInvoice->handle($charge, null, manual: false);
                        $charge->refresh();
                    }
                } catch (Throwable $exception) {
                    report($exception);
                    $invoiceToAttach = null;
                }
            }

            if ($invoiceToAttach !== null) {
                try {
                    $pdfBytes = $pdfRenderer->render($invoiceToAttach);
                    $attachedInvoiceNumber = $invoiceToAttach->number;
                } catch (Throwable $exception) {
                    report($exception);
                    $invoiceToAttach = null;
                    $attachedInvoiceNumber = null;
                    $pdfBytes = null;
                }
            }

            Mail::to($log->recipient_email)->send(new ClientPaymentReminderMail(
                workspace: $workspace,
                reminderType: $log->type,
                clientName: $client->greetingName(),
                purchaseTitle: $purchase->title,
                formattedAmount: $formattedAmount,
                dueDate: $dueDate,
                stage: $stage,
                daysOverdue: $daysOverdue,
                isSecondOverdue: $log->type === 'client_overdue' && $sentOverdueCount > 0,
                periodFormatted: $period,
                emailLogId: $log->id,
                invoiceNumber: $charge->invoice_number,
                chargeKind: $charge->kind,
                clientBusinessName: $client->displayName(),
                invoiceSentAt: $charge->invoice_sent_at !== null
                    ? CarbonImmutable::parse($charge->invoice_sent_at)
                    : null,
                attachedInvoiceNumber: $attachedInvoiceNumber,
                pdfBytes: $pdfBytes,
                charge: $charge,
            ));

            $sentAt = now();
            $log->update([
                'status' => 'sent',
                'sent_at' => $sentAt,
            ]);

            if ($invoiceToAttach !== null) {
                $invoiceToAttach->update(['sent_at' => $sentAt]);
                $charge->forceFill(['invoice_sent_at' => $sentAt])->save();
            }

            $activities->log($workspace, $purchase, 'email.sent', properties: [
                'type' => $log->type,
                'charge_id' => $charge->id,
                'client_id' => $client->id,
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
