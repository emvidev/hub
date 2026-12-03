<?php

namespace App\Services;

use App\Jobs\SendClientReminderJob;
use App\Jobs\SendOwnerDigestJob;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

class EmailDispatcher
{
    public function __construct(private readonly ReminderPlanner $planner) {}

    /**
     * Queue eligible digest and client reminder emails for a single workspace.
     *
     * @return array{digest_queued: int, reminders_queued: int}
     */
    public function dispatchForWorkspace(Workspace $workspace, ?CarbonImmutable $now = null): array
    {
        $localNow = ($now ?? CarbonImmutable::now($workspace->timezone))->timezone($workspace->timezone);
        $today = $localNow->startOfDay();
        $localDate = $today->toDateString();

        $digestQueued = 0;
        $remindersQueued = 0;

        if ($workspace->digest_enabled) {
            $owner = $workspace->users()->wherePivot('role', 'owner')->first();
            if ($owner instanceof User && $owner->email !== '') {
                $log = $this->createLogOnce([
                    'workspace_id' => $workspace->id,
                    'type' => 'digest',
                    'user_id' => $owner->id,
                    'recipient_email' => $owner->email,
                    'dedupe_key' => "digest:{$workspace->id}:{$localDate}",
                    'status' => 'queued',
                ]);

                if ($log !== null) {
                    SendOwnerDigestJob::dispatch($log->id, $localDate);
                    $digestQueued++;
                }
            }
        }

        if ($workspace->client_reminders_enabled) {
            $charges = Charge::withoutGlobalScope('workspace')
                ->with([
                    'workspace',
                    'purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
                    'purchase.client' => fn ($query) => $query->withoutGlobalScope('workspace'),
                ])
                ->where('workspace_id', $workspace->id)
                ->whereNull('paid_at')
                ->whereNull('voided_at')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '>=', $today->subDays(10)->toDateString())
                ->whereDate('due_date', '<=', $today->addDays(3)->toDateString())
                ->get();

            foreach ($charges as $charge) {
                $sentOverdueCount = EmailLog::withoutGlobalScope('workspace')
                    ->where('charge_id', $charge->id)
                    ->where('type', 'client_overdue')
                    ->where('status', 'sent')
                    ->count();

                $plan = $this->planner->planForCharge($charge, $today, $sentOverdueCount);

                if ($plan === null) {
                    continue;
                }

                $client = $charge->purchase->client;
                $log = $this->createLogOnce([
                    'workspace_id' => $workspace->id,
                    'type' => $plan['type'],
                    'charge_id' => $charge->id,
                    'client_id' => $client->id,
                    'recipient_email' => (string) $client->email,
                    'dedupe_key' => $plan['dedupe_key'],
                    'status' => 'queued',
                ]);

                if ($log !== null) {
                    SendClientReminderJob::dispatch($log->id);
                    $remindersQueued++;
                }
            }
        }

        return [
            'digest_queued' => $digestQueued,
            'reminders_queued' => $remindersQueued,
        ];
    }

    public function dispatchDeliveryDueTodayForWorkspace(Workspace $workspace, CarbonImmutable $localNow): int
    {
        if (! $workspace->client_reminders_enabled) {
            return 0;
        }

        $today = $localNow->startOfDay();
        $todayDate = $today->toDateString();
        $remindersQueued = 0;

        $charges = Charge::withoutGlobalScope('workspace')
            ->with([
                'workspace',
                'purchase' => fn ($query) => $query->withoutGlobalScope('workspace'),
                'purchase.client' => fn ($query) => $query->withoutGlobalScope('workspace'),
            ])
            ->where('workspace_id', $workspace->id)
            ->whereIn('kind', [Charge::KIND_FULL, Charge::KIND_BALANCE])
            ->whereNull('paid_at')
            ->whereNull('voided_at')
            ->whereDate('due_date', $todayDate)
            ->get();

        foreach ($charges as $charge) {
            $plan = $this->planner->planForCharge($charge, $today, 0);

            if ($plan === null || $plan['stage'] !== 'd0') {
                continue;
            }

            $client = $charge->purchase->client;
            $log = $this->createLogOnce([
                'workspace_id' => $workspace->id,
                'type' => $plan['type'],
                'charge_id' => $charge->id,
                'client_id' => $client->id,
                'recipient_email' => (string) $client->email,
                'dedupe_key' => $plan['dedupe_key'],
                'status' => 'queued',
            ]);

            if ($log !== null) {
                SendClientReminderJob::dispatch($log->id);
                $remindersQueued++;
            }
        }

        return $remindersQueued;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createLogOnce(array $attributes): ?EmailLog
    {
        try {
            return EmailLog::withoutGlobalScope('workspace')->create($attributes);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
