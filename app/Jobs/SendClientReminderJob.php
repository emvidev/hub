<?php

namespace App\Jobs;

use App\Mail\ClientPaymentReminderMail;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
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
                $start = CarbonImmutable::parse($charge->period_start)->format('M j');
                $end = CarbonImmutable::parse($charge->period_end)->format('M j, Y');
                $period = "{$start} – {$end}";
            }

            $dueDateFormatted = CarbonImmutable::parse($charge->due_date)->format('M j, Y');
            $formattedAmount = Currency::format($charge->amount_minor, $charge->currency);

            Mail::to($log->recipient_email)->send(new ClientPaymentReminderMail(
                workspace: $workspace,
                reminderType: $log->type,
                clientName: $client->name,
                purchaseTitle: $purchase->title,
                formattedAmount: $formattedAmount,
                dueDateFormatted: $dueDateFormatted,
                periodFormatted: $period,
                emailLogId: $log->id,
            ));

            $log->update([
                'status' => 'sent',
                'sent_at' => now(),
            ]);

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
