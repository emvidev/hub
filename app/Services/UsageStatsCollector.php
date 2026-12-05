<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Feedback;
use App\Models\Invoice;
use App\Models\MailSendCount;
use App\Models\PlanPayment;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

    /**
     * Collect global metrics for the app owner admin dashboard.
     *
     * @return array<string, mixed>
     */
    public function collectAdminDashboard(?CarbonImmutable $now = null): array
    {
        $nowUtc = ($now ?? CarbonImmutable::now('UTC'))->timezone('UTC');
        $nowJakarta = $nowUtc->timezone('Asia/Jakarta');
        $base = $this->collect($nowUtc);

        $since30d = $nowUtc->subDays(30);
        $jakartaMonthStart = $nowJakarta->startOfMonth();
        $jakartaMonthEnd = $nowJakarta->endOfMonth();
        $jakartaLastMonthStart = $jakartaMonthStart->subMonth();
        $jakartaLastMonthEnd = $jakartaMonthStart->subSecond();

        // 1. Self-funding
        $proPriceIdr = max(1, (int) config('plans.pro.price_idr', 99000));
        $upgradeCostIdr = max(1, (int) config('hub.resend_plan.upgrade_cost_idr', 330000));
        $rawCosts = config('hub.running_costs', []);
        $runningCosts = [];
        $runningCostsTotalIdr = 0;
        $resendCostIdr = 0;

        if (is_array($rawCosts)) {
            foreach ($rawCosts as $item) {
                if (! is_array($item) || ! is_string($item['label'] ?? null)) {
                    continue;
                }
                $idr = max(0, (int) ($item['idr'] ?? 0));
                $runningCosts[] = [
                    'label' => $item['label'],
                    'idr' => $idr,
                ];
                $runningCostsTotalIdr += $idr;
                if (strcasecmp($item['label'], 'Resend') === 0) {
                    $resendCostIdr = $idr;
                }
            }
        }

        $proRevenueThisMonth = (int) PlanPayment::query()
            ->where('status', PlanPayment::STATUS_PAID)
            ->whereBetween('paid_at', [$jakartaMonthStart->utc(), $jakartaMonthEnd->utc()])
            ->sum('amount_idr');

        $proRevenueLastMonth = (int) PlanPayment::query()
            ->where('status', PlanPayment::STATUS_PAID)
            ->whereBetween('paid_at', [$jakartaLastMonthStart->utc(), $jakartaLastMonthEnd->utc()])
            ->sum('amount_idr');

        $activeProCount = Workspace::query()
            ->where('plan', 'pro')
            ->where('plan_expires_at', '>', $nowUtc)
            ->count();

        $mrrIdr = $activeProCount * $proPriceIdr;
        $breakEvenCovered = $mrrIdr >= $runningCostsTotalIdr;
        $surplusIdr = max(0, $mrrIdr - $runningCostsTotalIdr);
        $subscribersNeeded = $breakEvenCovered
            ? 0
            : (int) ceil(($runningCostsTotalIdr - $mrrIdr) / $proPriceIdr);
        $resendUpgradeSubscribers = (int) ceil(($runningCostsTotalIdr + $upgradeCostIdr) / $proPriceIdr);

        // 2. Email sending vs Resend Free (UTC)
        $dailyLimit = max(1, (int) config('hub.resend_plan.daily_limit', 100));
        $monthlyLimit = max(1, (int) config('hub.resend_plan.monthly_limit', 3000));
        $domainsLimit = max(1, (int) config('hub.resend_plan.domains_limit', 3));

        $todayUtcDate = $nowUtc->toDateString();
        $monthStartUtcDate = $nowUtc->startOfMonth()->toDateString();
        $seriesStartUtc = $nowUtc->subDays(29)->startOfDay();

        $countsByDate = MailSendCount::query()
            ->whereDate('date', '>=', min($monthStartUtcDate, $seriesStartUtc->toDateString()))
            ->whereDate('date', '<=', $todayUtcDate)
            ->get()
            ->mapWithKeys(fn (MailSendCount $row): array => [CarbonImmutable::parse($row->date)->toDateString() => (int) $row->sent]);

        $todaySent = $countsByDate->get($todayUtcDate, 0);
        $monthSent = $countsByDate
            ->filter(fn (int $sent, string $date): bool => $date >= $monthStartUtcDate && $date <= $todayUtcDate)
            ->sum();

        $monthProjected = (int) round(($monthSent / max(1, $nowUtc->day)) * $nowUtc->daysInMonth);

        $series30d = [];
        $maxDaySent = 1;
        $busiestDay = ['date' => $todayUtcDate, 'sent' => 0];
        for ($i = 29; $i >= 0; $i--) {
            $day = $nowUtc->subDays($i);
            $dateStr = $day->toDateString();
            $sent = $countsByDate->get($dateStr, 0);
            if ($sent > $maxDaySent) {
                $maxDaySent = $sent;
            }
            if ($sent >= $busiestDay['sent']) {
                $busiestDay = ['date' => $day->format('M j'), 'sent' => $sent];
            }
            $series30d[] = [
                'date' => $day->format('M j'),
                'sent' => $sent,
            ];
        }
        $series30d = array_map(
            fn (array $point): array => [
                'date' => $point['date'],
                'sent' => $point['sent'],
                'height_pct' => $point['sent'] > 0 ? max(6, (int) round(($point['sent'] / $maxDaySent) * 100)) : 2,
            ],
            $series30d
        );

        $loggedSent30d = EmailLog::withoutGlobalScope('workspace')
            ->where('sent_at', '>=', $since30d)
            ->count();
        $rateDenominator = max(1, $loggedSent30d + $base['bounces_30d'] + $base['complaints_30d']);
        $bounceRate30d = round(($base['bounces_30d'] / $rateDenominator) * 100, 2);
        $complaintRate30d = round(($base['complaints_30d'] / $rateDenominator) * 100, 2);

        // 3. Growth
        $workspacesActive30d = Activity::withoutGlobalScope('workspace')
            ->where('created_at', '>=', $since30d)
            ->distinct('workspace_id')
            ->count('workspace_id');

        // 4. Usage
        $hubInvoicesThisMonth = Invoice::withoutGlobalScope('workspace')
            ->whereBetween('issued_on', [$jakartaMonthStart->toDateString(), $jakartaMonthEnd->toDateString()])
            ->count();

        $paymentsReceived30d = Charge::withoutGlobalScope('workspace')
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $since30d)
            ->count();

        // 5. Upgrade candidates (Free workspaces >= 80% of any Free limit)
        $upgradeCandidates = $this->collectUpgradeCandidates($nowUtc, $jakartaMonthStart, $jakartaMonthEnd);

        // 6. Pro
        $expiringSoon = Workspace::query()
            ->where('plan', 'pro')
            ->where('plan_expires_at', '>', $nowUtc)
            ->where('plan_expires_at', '<=', $nowUtc->addDays(7))
            ->with(['users' => fn ($q) => $q->wherePivot('role', 'owner')])
            ->orderBy('plan_expires_at')
            ->get()
            ->map(function (Workspace $ws): array {
                $owner = $ws->users->first();

                return [
                    'workspace_name' => $ws->name,
                    'owner_email' => $owner !== null ? $owner->email : '—',
                    'expires_at' => $ws->plan_expires_at !== null
                        ? CarbonImmutable::parse($ws->plan_expires_at)->timezone('Asia/Jakarta')->format('M j, Y')
                        : '—',
                ];
            })
            ->all();

        $recentPayments = PlanPayment::query()
            ->latest('created_at')
            ->limit(10)
            ->get()
            ->map(fn (PlanPayment $payment): array => [
                'date' => CarbonImmutable::parse($payment->created_at)->timezone('Asia/Jakarta')->format('M j, Y H:i'),
                'workspace_name' => $payment->workspace_name,
                'months' => $payment->months,
                'amount_idr' => $payment->amount_idr,
                'status' => $payment->status,
                'channel' => $payment->payment_channel ?? '—',
            ])
            ->all();

        $stalePendingCount = PlanPayment::query()
            ->where('status', PlanPayment::STATUS_PENDING)
            ->where('created_at', '<', $nowUtc->subHour())
            ->count();

        $failedPayments7dCount = PlanPayment::query()
            ->where('status', PlanPayment::STATUS_FAILED)
            ->where('created_at', '>=', $nowUtc->subDays(7))
            ->count();

        // 7. Feedback
        $openStatuses = [Feedback::STATUS_NEW, Feedback::STATUS_UNDER_REVIEW, Feedback::STATUS_PLANNED];
        $openBugsCount = Feedback::withoutGlobalScope('workspace')
            ->where('type', Feedback::TYPE_BUG)
            ->whereIn('status', $openStatuses)
            ->count();
        $openFeaturesCount = Feedback::withoutGlobalScope('workspace')
            ->where('type', Feedback::TYPE_FEATURE)
            ->whereIn('status', $openStatuses)
            ->count();

        return [
            'generated_at_jakarta' => $nowJakarta->format('M j, Y H:i').' WIB',
            'self_funding' => [
                'pro_revenue_this_month_idr' => $proRevenueThisMonth,
                'pro_revenue_last_month_idr' => $proRevenueLastMonth,
                'active_pro_workspaces' => $activeProCount,
                'mrr_idr' => $mrrIdr,
                'running_costs' => $runningCosts,
                'running_costs_total_idr' => $runningCostsTotalIdr,
                'resend_cost_idr' => $resendCostIdr,
                'upgrade_cost_idr' => $upgradeCostIdr,
                'break_even_covered' => $breakEvenCovered,
                'surplus_idr' => $surplusIdr,
                'subscribers_needed' => $subscribersNeeded,
                'resend_upgrade_subscribers' => $resendUpgradeSubscribers,
                'progress_pct' => $runningCostsTotalIdr > 0
                    ? min(100, (int) round(($mrrIdr / $runningCostsTotalIdr) * 100))
                    : 100,
            ],
            'email' => [
                'today_sent' => $todaySent,
                'daily_limit' => $dailyLimit,
                'today_pct' => min(100, (int) round(($todaySent / $dailyLimit) * 100)),
                'month_sent' => $monthSent,
                'monthly_limit' => $monthlyLimit,
                'month_pct' => min(100, (int) round(($monthSent / $monthlyLimit) * 100)),
                'month_projected' => $monthProjected,
                'projected_pct' => min(100, (int) round(($monthProjected / $monthlyLimit) * 100)),
                'busiest_day' => $busiestDay,
                'series_30d' => $series30d,
                'bounces_30d' => $base['bounces_30d'],
                'complaints_30d' => $base['complaints_30d'],
                'bounce_rate_30d' => $bounceRate30d,
                'complaint_rate_30d' => $complaintRate30d,
                'domains_in_use' => 1,
                'domains_limit' => $domainsLimit,
            ],
            'growth' => [
                'users_total' => $base['users_total'],
                'users_new_7d' => $base['users_new_7d'],
                'users_new_30d' => $base['users_new_30d'],
                'users_verified' => $base['users_verified'],
                'workspaces_total' => $base['workspaces_total'],
                'workspaces_active_30d' => $workspacesActive30d,
                'workspaces_free' => max(0, $base['workspaces_total'] - $activeProCount),
                'workspaces_pro' => $activeProCount,
            ],
            'usage' => [
                'clients_total' => $base['clients_total'],
                'purchases_recurring' => $base['purchases_recurring'],
                'purchases_one_time' => $base['purchases_one_time'],
                'client_reminders_30d' => $base['client_reminders_30d'],
                'hub_invoices_this_month' => $hubInvoicesThisMonth,
                'payments_received_30d' => $paymentsReceived30d,
            ],
            'upgrade_candidates' => $upgradeCandidates,
            'pro' => [
                'expiring_soon' => $expiringSoon,
                'recent_payments' => $recentPayments,
                'stale_pending_count' => $stalePendingCount,
                'failed_7d_count' => $failedPayments7dCount,
            ],
            'feedback' => [
                'open_bugs' => $openBugsCount,
                'open_features' => $openFeaturesCount,
            ],
        ];
    }

    /**
     * @return list<array{workspace_name: string, owner_email: string, limit_label: string, used: int, limit: int, pct: int}>
     */
    private function collectUpgradeCandidates(CarbonImmutable $nowUtc, CarbonImmutable $jakartaMonthStart, CarbonImmutable $jakartaMonthEnd): array
    {
        $limits = [
            'clients' => max(1, (int) config('plans.free.clients', 25)),
            'catalog_items' => max(1, (int) config('plans.free.catalog_items', 25)),
            'active_purchases' => max(1, (int) config('plans.free.active_purchases', 50)),
            'hub_invoices_this_month' => max(1, (int) config('plans.free.hub_invoices_per_month', 10)),
        ];

        $freeWorkspaces = Workspace::query()
            ->where(function ($query) use ($nowUtc): void {
                $query->where('plan', '!=', 'pro')
                    ->orWhereNull('plan_expires_at')
                    ->orWhere('plan_expires_at', '<=', $nowUtc);
            })
            ->with(['users' => fn ($q) => $q->wherePivot('role', 'owner')])
            ->get();

        if ($freeWorkspaces->isEmpty()) {
            return [];
        }

        $clientCounts = Client::withoutGlobalScope('workspace')
            ->whereNull('archived_at')
            ->select('workspace_id', DB::raw('COUNT(*) as total'))
            ->groupBy('workspace_id')
            ->pluck('total', 'workspace_id');

        $catalogCounts = CatalogItem::withoutGlobalScope('workspace')
            ->whereNull('archived_at')
            ->select('workspace_id', DB::raw('COUNT(*) as total'))
            ->groupBy('workspace_id')
            ->pluck('total', 'workspace_id');

        $purchaseCounts = Purchase::withoutGlobalScope('workspace')
            ->whereIn('status', ['active', 'paused'])
            ->select('workspace_id', DB::raw('COUNT(*) as total'))
            ->groupBy('workspace_id')
            ->pluck('total', 'workspace_id');

        $invoiceCounts = Invoice::withoutGlobalScope('workspace')
            ->whereBetween('issued_on', [$jakartaMonthStart->toDateString(), $jakartaMonthEnd->toDateString()])
            ->select('workspace_id', DB::raw('COUNT(*) as total'))
            ->groupBy('workspace_id')
            ->pluck('total', 'workspace_id');

        $candidates = [];

        foreach ($freeWorkspaces as $ws) {
            $checks = [
                ['label' => 'Clients', 'used' => (int) ($clientCounts[$ws->id] ?? 0), 'limit' => $limits['clients']],
                ['label' => 'Catalogue', 'used' => (int) ($catalogCounts[$ws->id] ?? 0), 'limit' => $limits['catalog_items']],
                ['label' => 'Active purchases', 'used' => (int) ($purchaseCounts[$ws->id] ?? 0), 'limit' => $limits['active_purchases']],
                ['label' => 'Hub invoices', 'used' => (int) ($invoiceCounts[$ws->id] ?? 0), 'limit' => $limits['hub_invoices_this_month']],
            ];

            $best = null;
            foreach ($checks as $check) {
                $pct = (int) round(($check['used'] / $check['limit']) * 100);
                if ($pct >= 80 && ($best === null || $pct > $best['pct'])) {
                    $owner = $ws->users->first();
                    $best = [
                        'workspace_name' => $ws->name,
                        'owner_email' => $owner !== null ? $owner->email : '—',
                        'limit_label' => $check['label'],
                        'used' => $check['used'],
                        'limit' => $check['limit'],
                        'pct' => $pct,
                    ];
                }
            }

            if ($best !== null) {
                $candidates[] = $best;
            }
        }

        usort($candidates, fn (array $a, array $b): int => $b['pct'] <=> $a['pct']);

        return array_slice($candidates, 0, 20);
    }
}
