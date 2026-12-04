<?php

namespace App\Jobs;

use App\Mail\OwnerDailyDigestMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendOwnerDigestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $emailLogId,
        public readonly string $localDate,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(CurrentWorkspace $currentWorkspace): void
    {
        $log = EmailLog::withoutGlobalScope('workspace')->find($this->emailLogId);

        if ($log === null || $log->status !== 'queued') {
            return;
        }

        $workspace = Workspace::query()->find($log->workspace_id);

        if ($workspace === null || ! $workspace->digest_enabled) {
            $log->update(['status' => 'skipped']);

            return;
        }

        $currentWorkspace->set($workspace);

        try {
            $today = $workspace->today();
            $todayDate = $today->toDateString();

            $overdue = Charge::query()
                ->with(['purchase.client'])
                ->overdue($workspace)
                ->orderBy('due_date')
                ->get();

            $dueToday = Charge::query()
                ->with(['purchase.client'])
                ->dueBetween($todayDate, $todayDate)
                ->orderBy('id')
                ->get();

            $hubInvoicesOn = InvoiceSettings::forWorkspace($workspace)->enabled;
            $hubInvoicesOn = InvoiceSettings::forWorkspace($workspace)->enabled;
            $invoiceToSend = $workspace->invoice_reminders_enabled
                ? Charge::query()
                    ->with(['purchase.client'])
                    ->dueBetween($today, $today->addDays(7))
                    ->whereNull('invoice_sent_at')
                    ->when($hubInvoicesOn, fn ($query) => $query->whereHas('purchase', fn ($purchaseQuery) => $purchaseQuery->where('auto_invoice', false)))
                    ->orderBy('due_date')
                    ->get()
                : collect();

            $dueSoon = Charge::query()
                ->with(['purchase.client'])
                ->dueBetween($today->addDay(), $today->addDays(7))
                ->orderBy('due_date')
                ->get();

            $deadlines = Purchase::query()
                ->with('client')
                ->where('type', 'one_time')
                ->where('status', 'active')
                ->where('work_status', '!=', Purchase::WORK_DELIVERED)
                ->whereNotNull('deadline')
                ->whereDate('deadline', '>=', $todayDate)
                ->whereDate('deadline', '<=', $today->addDays(3)->toDateString())
                ->orderBy('deadline')
                ->get();

            $yesterdayStartUtc = $today->subDay()->startOfDay()->utc();
            $yesterdayEndUtc = $today->subDay()->endOfDay()->utc();

            $generatedYesterday = Charge::query()
                ->with(['purchase.client'])
                ->whereHas('purchase', fn ($query) => $query->where('type', 'recurring'))
                ->whereBetween('created_at', [$yesterdayStartUtc, $yesterdayEndUtc])
                ->orderBy('due_date')
                ->get();

            $bouncedClients = Client::query()
                ->whereNotNull('email_bounced_at')
                ->whereBetween('email_bounced_at', [$yesterdayStartUtc, $yesterdayEndUtc])
                ->orderBy('name')
                ->get();

            $failedEmails = EmailLog::query()
                ->where('status', 'failed')
                ->where('type', '!=', 'digest')
                ->whereBetween('updated_at', [$yesterdayStartUtc, $yesterdayEndUtc])
                ->get();

            $sections = [
                'overdue' => $overdue,
                'due_today' => $dueToday,
                'invoice_to_send' => $invoiceToSend,
                'due_soon' => $dueSoon,
                'deadlines' => $deadlines,
                'generated_yesterday' => $generatedYesterday,
                'bounced_clients' => $bouncedClients,
                'failed_emails' => $failedEmails,
            ];

            $entitlements = app(PlanEntitlements::class);
            $monthKey = $workspace->today()->format('Y-m');
            $limitNoticeKey = "hub-invoice-limit:{$workspace->id}:{$monthKey}";
            $showInvoiceLimitNotice = ! $workspace->isPro()
                && ! $entitlements->canIssueHubInvoice($workspace)
                && ! EmailLog::withoutGlobalScope('workspace')->where('dedupe_key', $limitNoticeKey)->exists();

            $allEmpty = collect($sections)->every(fn ($collection): bool => $collection->isEmpty()) && ! $showInvoiceLimitNotice;

            if ($allEmpty) {
                $log->update(['status' => 'skipped']);

                return;
            }

            Mail::to($log->recipient_email)->send(new OwnerDailyDigestMail(
                workspace: $workspace,
                localDate: $this->localDate,
                sections: $sections,
                showInvoiceLimitNotice: $showInvoiceLimitNotice,
            ));

            $log->update([
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            if ($showInvoiceLimitNotice) {
                EmailLog::withoutGlobalScope('workspace')->firstOrCreate(
                    ['dedupe_key' => $limitNoticeKey],
                    [
                        'workspace_id' => $workspace->id,
                        'type' => 'owner_invoice_limit_notice',
                        'recipient_email' => $log->recipient_email,
                        'status' => 'sent',
                        'sent_at' => now(),
                    ],
                );
            }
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
