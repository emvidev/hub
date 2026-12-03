<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Feedback;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

class UsageStatsCollector
{
    /**
     * Collect aggregate, PII-free usage counts across all workspaces.
     *
     * @return array{
     *     users_total: int,
     *     users_new_7d: int,
     *     users_new_30d: int,
     *     users_verified: int,
     *     workspaces_total: int,
     *     workspaces_with_purchase: int,
     *     workspaces_active_7d: int,
     *     clients_total: int,
     *     purchases_total: int,
     *     purchases_one_time: int,
     *     purchases_recurring: int,
     *     payments_received_7d: int,
     *     client_reminders_7d: int,
     *     client_reminders_30d: int,
     *     bounces_30d: int,
     *     complaints_30d: int,
     *     digests_7d: int,
     *     feedback_bugs_7d: int,
     *     feedback_features_7d: int,
     * }
     */
    public function collect(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $since7d = $now->subDays(7);
        $since30d = $now->subDays(30);

        $clientReminderTypes = ['client_due_soon', 'client_due_today', 'client_overdue'];

        return [
            'users_total' => User::query()->count(),
            'users_new_7d' => User::query()->where('created_at', '>=', $since7d)->count(),
            'users_new_30d' => User::query()->where('created_at', '>=', $since30d)->count(),
            'users_verified' => User::query()->whereNotNull('email_verified_at')->count(),
            'workspaces_total' => Workspace::query()->count(),
            'workspaces_with_purchase' => Purchase::withoutGlobalScope('workspace')
                ->distinct('workspace_id')
                ->count('workspace_id'),
            'workspaces_active_7d' => Activity::withoutGlobalScope('workspace')
                ->where('created_at', '>=', $since7d)
                ->distinct('workspace_id')
                ->count('workspace_id'),
            'clients_total' => Client::withoutGlobalScope('workspace')->count(),
            'purchases_total' => Purchase::withoutGlobalScope('workspace')->count(),
            'purchases_one_time' => Purchase::withoutGlobalScope('workspace')->where('type', 'one_time')->count(),
            'purchases_recurring' => Purchase::withoutGlobalScope('workspace')->where('type', 'recurring')->count(),
            'payments_received_7d' => Charge::withoutGlobalScope('workspace')
                ->whereNotNull('paid_at')
                ->where('paid_at', '>=', $since7d)
                ->count(),
            'client_reminders_7d' => EmailLog::withoutGlobalScope('workspace')
                ->where('status', 'sent')
                ->whereIn('type', $clientReminderTypes)
                ->where('sent_at', '>=', $since7d)
                ->count(),
            'client_reminders_30d' => EmailLog::withoutGlobalScope('workspace')
                ->where('status', 'sent')
                ->whereIn('type', $clientReminderTypes)
                ->where('sent_at', '>=', $since30d)
                ->count(),
            'bounces_30d' => EmailLog::withoutGlobalScope('workspace')
                ->where('status', 'bounced')
                ->where('updated_at', '>=', $since30d)
                ->count(),
            'complaints_30d' => EmailLog::withoutGlobalScope('workspace')
                ->where('status', 'complained')
                ->where('updated_at', '>=', $since30d)
                ->count(),
            'digests_7d' => EmailLog::withoutGlobalScope('workspace')
                ->where('status', 'sent')
                ->where('type', 'digest')
                ->where('sent_at', '>=', $since7d)
                ->count(),
            'feedback_bugs_7d' => Feedback::withoutGlobalScope('workspace')
                ->where('type', Feedback::TYPE_BUG)
                ->where('created_at', '>=', $since7d)
                ->count(),
            'feedback_features_7d' => Feedback::withoutGlobalScope('workspace')
                ->where('type', Feedback::TYPE_FEATURE)
                ->where('created_at', '>=', $since7d)
                ->count(),
        ];
    }
}
