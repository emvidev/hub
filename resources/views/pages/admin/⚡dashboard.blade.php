<?php

use App\Services\UsageStatsCollector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Admin Dashboard')] class extends Component
{
    public const string CACHE_KEY = 'admin:dashboard:stats';

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    public function refreshStats(): void
    {
        abort_unless(Gate::allows('admin'), 404);
        Cache::forget(self::CACHE_KEY);
        unset($this->stats);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function stats(): array
    {
        abort_unless(Gate::allows('admin'), 404);

        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(5),
            fn (): array => app(UsageStatsCollector::class)->collectAdminDashboard(),
        );
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Admin dashboard') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">
                {{ __('Global Hub metrics (dates in Asia/Jakarta) · Last updated :time', ['time' => $this->stats['generated_at_jakarta']]) }}
            </p>
        </div>

        <x-ui.button type="button" variant="secondary" icon="refresh" wire:click="refreshStats" wire:loading.attr="disabled">
            {{ __('Refresh') }}
        </x-ui.button>
    </div>

    @php
        $selfFunding = $this->stats['self_funding'];
        $email = $this->stats['email'];
        $growth = $this->stats['growth'];
        $usage = $this->stats['usage'];
        $candidates = $this->stats['upgrade_candidates'];
        $pro = $this->stats['pro'];
        $feedback = $this->stats['feedback'];

        $emailColorClass = static function (int $used, int $limit): string {
            $pct = ($used / max(1, $limit)) * 100;

            return match (true) {
                $pct > 85 => 'bg-red-500',
                $pct >= 60 => 'bg-amber-500',
                default => 'bg-emerald-500',
            };
        };

        $emailCloseToLimits = (($email['today_sent'] / max(1, $email['daily_limit'])) * 100) >= 60
            || (($email['month_sent'] / max(1, $email['monthly_limit'])) * 100) >= 60
            || (($email['month_projected'] / max(1, $email['monthly_limit'])) * 100) >= 60;

        $costBreakdownParts = collect($selfFunding['running_costs'])
            ->map(fn (array $cost): string => $cost['label'].' '.($cost['idr'] === 0 ? __('free') : 'IDR '.number_format($cost['idr'], 0, ',', '.')))
            ->implode(' · ');
    @endphp

    {{-- 1. Does Hub pay for itself? --}}
    <x-ui.card class="space-y-4">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <x-ui.heading size="md">{{ __('Does Hub pay for itself?') }}</x-ui.heading>
            <x-ui.status-pill
                :status="$selfFunding['break_even_covered'] ? 'received' : 'neutral'"
                :label="$selfFunding['break_even_covered'] ? __('Covered') : __('In progress')"
            />
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-border-subtle p-3.5">
                <p class="text-xs text-ink-muted">{{ __('Pro revenue (this month)') }}</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-ink">IDR {{ number_format($selfFunding['pro_revenue_this_month_idr'], 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-border-subtle p-3.5">
                <p class="text-xs text-ink-muted">{{ __('Pro revenue (last month)') }}</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-ink">IDR {{ number_format($selfFunding['pro_revenue_last_month_idr'], 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-border-subtle p-3.5">
                <p class="text-xs text-ink-muted">{{ __('Active Pro workspaces') }}</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-ink">{{ number_format($selfFunding['active_pro_workspaces']) }}</p>
            </div>
            <div class="rounded-xl border border-border-subtle p-3.5">
                <p class="text-xs text-ink-muted">{{ __('Monthly recurring revenue') }}</p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-ink">IDR {{ number_format($selfFunding['mrr_idr'], 0, ',', '.') }}</p>
            </div>
        </div>

        <div class="space-y-2.5 rounded-xl border border-border-subtle bg-surface-subtle/50 p-4">
            @if ($selfFunding['break_even_covered'])
                <p class="text-sm font-medium text-emerald-700 dark:text-emerald-400">
                    {{ __('Hub pays for itself: +IDR :surplus / month', ['surplus' => number_format($selfFunding['surplus_idr'], 0, ',', '.')]) }}
                </p>
            @else
                <p class="text-sm font-medium text-ink">
                    {{ __('Pro income IDR :mrr / month · running costs IDR :total · :count more Pro :label to cover them', [
                        'mrr' => number_format($selfFunding['mrr_idr'], 0, ',', '.'),
                        'total' => number_format($selfFunding['running_costs_total_idr'], 0, ',', '.'),
                        'count' => $selfFunding['subscribers_needed'],
                        'label' => $selfFunding['subscribers_needed'] === 1 ? 'subscriber' : 'subscribers',
                    ]) }}
                </p>
                <div class="h-2 w-full overflow-hidden rounded-full bg-surface-subtle">
                    <div class="h-full rounded-full bg-accent transition-all" style="width: {{ $selfFunding['progress_pct'] }}%"></div>
                </div>
            @endif

            <p class="text-xs text-ink-muted">
                {{ $costBreakdownParts }} · {{ __('Total IDR :total', ['total' => number_format($selfFunding['running_costs_total_idr'], 0, ',', '.')]) }}
            </p>

            @if ($selfFunding['resend_cost_idr'] === 0)
                <p class="text-xs text-ink-muted">
                    {{ __("Upgrading Resend would add IDR :upgrade → you'd need :count Pro subscribers to cover everything.", [
                        'upgrade' => number_format($selfFunding['upgrade_cost_idr'], 0, ',', '.'),
                        'count' => $selfFunding['resend_upgrade_subscribers'],
                    ]) }}
                    @if ($emailCloseToLimits)
                        <span class="font-medium text-amber-700 dark:text-amber-400">{{ __("Email sending is close to Resend Free's limits.") }}</span>
                    @endif
                </p>
            @endif
        </div>
    </x-ui.card>

    {{-- 2. Email sending vs Resend Free --}}
    <x-ui.card class="space-y-5">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <x-ui.heading size="md">{{ __('Email sending vs Resend Free (UTC)') }}</x-ui.heading>
            <span class="text-xs text-ink-muted">
                {{ __('Sending domains: :used/:limit (emvi.dev)', ['used' => $email['domains_in_use'], 'limit' => $email['domains_limit']]) }}
            </span>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-2 rounded-xl border border-border-subtle p-3.5">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium text-ink">{{ __('Today (UTC)') }}</span>
                    <span class="tabular-nums text-ink-muted">{{ $email['today_sent'] }} / {{ number_format($email['daily_limit']) }}</span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-surface-subtle">
                    <div class="h-full rounded-full {{ $emailColorClass($email['today_sent'], $email['daily_limit']) }}" style="width: {{ $email['today_pct'] }}%"></div>
                </div>
            </div>

            <div class="space-y-2 rounded-xl border border-border-subtle p-3.5">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium text-ink">{{ __('This month (UTC)') }}</span>
                    <span class="tabular-nums text-ink-muted">{{ number_format($email['month_sent']) }} / {{ number_format($email['monthly_limit']) }}</span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-surface-subtle">
                    <div class="h-full rounded-full {{ $emailColorClass($email['month_sent'], $email['monthly_limit']) }}" style="width: {{ $email['month_pct'] }}%"></div>
                </div>
            </div>

            <div class="space-y-2 rounded-xl border border-border-subtle p-3.5">
                <div class="flex items-center justify-between text-sm">
                    <span class="font-medium text-ink">{{ __('Projected month') }}</span>
                    <span class="tabular-nums text-ink-muted">{{ number_format($email['month_projected']) }} / {{ number_format($email['monthly_limit']) }}</span>
                </div>
                <div class="h-2 w-full overflow-hidden rounded-full bg-surface-subtle">
                    <div class="h-full rounded-full {{ $emailColorClass($email['month_projected'], $email['monthly_limit']) }}" style="width: {{ $email['projected_pct'] }}%"></div>
                </div>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-3 text-sm">
            <div class="rounded-xl border border-border-subtle p-3">
                <p class="text-xs text-ink-muted">{{ __('Busiest day (30d)') }}</p>
                <p class="mt-0.5 font-semibold tabular-nums text-ink">{{ $email['busiest_day']['date'] }} ({{ $email['busiest_day']['sent'] }})</p>
            </div>
            <div class="rounded-xl border border-border-subtle p-3">
                <p class="text-xs text-ink-muted">{{ __('Bounce rate (30d)') }}</p>
                <p class="mt-0.5 font-semibold tabular-nums text-ink">{{ $email['bounce_rate_30d'] }}% ({{ $email['bounces_30d'] }})</p>
            </div>
            <div class="rounded-xl border border-border-subtle p-3">
                <p class="text-xs text-ink-muted">{{ __('Complaint rate (30d)') }}</p>
                <p class="mt-0.5 font-semibold tabular-nums text-ink">{{ $email['complaint_rate_30d'] }}% ({{ $email['complaints_30d'] }})</p>
            </div>
        </div>

        <div class="space-y-2">
            <p class="text-xs font-medium text-ink-muted">{{ __('Last 30 days (UTC daily sends)') }}</p>
            <div class="flex h-24 items-end gap-1 rounded-xl border border-border-subtle bg-surface-subtle/40 px-3 py-2" aria-label="{{ __('30-day daily email sends chart') }}">
                @foreach ($email['series_30d'] as $bar)
                    <div
                        class="flex-1 rounded-t bg-accent/80 transition-all hover:bg-accent"
                        style="height: {{ $bar['height_pct'] }}%"
                        title="{{ $bar['date'] }}: {{ $bar['sent'] }}"
                    ></div>
                @endforeach
            </div>
        </div>
    </x-ui.card>

    {{-- 3. Growth & 4. Usage --}}
    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card class="space-y-4">
            <x-ui.heading size="md">{{ __('Growth') }}</x-ui.heading>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Users total') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($growth['users_total']) }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Verified users') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($growth['users_verified']) }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('New users (7d / 30d)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ $growth['users_new_7d'] }} / {{ $growth['users_new_30d'] }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Workspaces (active 30d)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ $growth['workspaces_total'] }} ({{ $growth['workspaces_active_30d'] }})</p>
                </div>
                <div class="col-span-2 rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Free vs Pro workspaces') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ $growth['workspaces_free'] }} {{ __('Free') }} · {{ $growth['workspaces_pro'] }} {{ __('Pro') }}</p>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card class="space-y-4">
            <x-ui.heading size="md">{{ __('Usage') }}</x-ui.heading>
            <div class="grid grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Clients') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($usage['clients_total']) }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Purchases (rec / 1x)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ $usage['purchases_recurring'] }} / {{ $usage['purchases_one_time'] }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Client reminders (30d)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($usage['client_reminders_30d']) }}</p>
                </div>
                <div class="rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Hub invoices (this month)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($usage['hub_invoices_this_month']) }}</p>
                </div>
                <div class="col-span-2 rounded-xl border border-border-subtle p-3">
                    <p class="text-xs text-ink-muted">{{ __('Payments marked received (30d)') }}</p>
                    <p class="mt-0.5 text-lg font-semibold tabular-nums text-ink">{{ number_format($usage['payments_received_30d']) }}</p>
                </div>
            </div>
        </x-ui.card>
    </div>

    {{-- 5. Upgrade candidates --}}
    <x-ui.card class="space-y-4">
        <div class="flex items-center justify-between">
            <x-ui.heading size="md">{{ __('Upgrade candidates') }}</x-ui.heading>
            <span class="text-xs text-ink-muted">{{ __('Free workspaces at ≥ 80% of a limit') }}</span>
        </div>

        @if ($candidates === [])
            <x-ui.text size="sm" class="text-ink-muted">{{ __('No Free workspaces at 80% or more right now.') }}</x-ui.text>
        @else
            <div class="overflow-x-auto rounded-xl border border-border-subtle">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                        <tr>
                            <th class="px-4 py-2.5">{{ __('Workspace') }}</th>
                            <th class="px-4 py-2.5">{{ __('Owner') }}</th>
                            <th class="px-4 py-2.5">{{ __('Limit') }}</th>
                            <th class="px-4 py-2.5 text-right">{{ __('Usage') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-subtle">
                        @foreach ($candidates as $row)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-ink">{{ $row['workspace_name'] }}</td>
                                <td class="px-4 py-2.5 text-ink-muted">{{ $row['owner_email'] }}</td>
                                <td class="px-4 py-2.5 text-ink">{{ $row['limit_label'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums font-medium text-ink">{{ $row['used'] }}/{{ $row['limit'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    {{-- 6. Pro & 7. Feedback --}}
    <x-ui.card class="space-y-5">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <x-ui.heading size="md">{{ __('Pro & DOKU') }}</x-ui.heading>
            <div class="flex flex-wrap gap-2 text-xs">
                <span class="rounded-full bg-surface-subtle px-2.5 py-1 text-ink-muted">
                    {{ __('Pending > 1h: :count', ['count' => $pro['stale_pending_count']]) }}
                </span>
                <span class="rounded-full bg-surface-subtle px-2.5 py-1 text-ink-muted">
                    {{ __('Failed (7d): :count', ['count' => $pro['failed_7d_count']]) }}
                </span>
            </div>
        </div>

        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <p class="text-xs font-medium text-ink-muted">{{ __('Pro ending in the next 7 days') }}</p>
                <a href="{{ route('admin.subscribers') }}" wire:navigate class="text-xs font-medium text-ink underline underline-offset-4 hover:text-ink-muted">{{ __('View subscribers') }}</a>
            </div>
            @if ($pro['expiring_soon'] === [])
                <x-ui.text size="sm" class="text-ink-muted">{{ __('None ending in the next 7 days.') }}</x-ui.text>
            @else
                <div class="overflow-x-auto rounded-xl border border-border-subtle">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                            <tr>
                                <th class="px-4 py-2.5">{{ __('Workspace') }}</th>
                                <th class="px-4 py-2.5">{{ __('Owner') }}</th>
                                <th class="px-4 py-2.5 text-right">{{ __('Ends') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            @foreach ($pro['expiring_soon'] as $item)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium text-ink">{{ $item['workspace_name'] }}</td>
                                    <td class="px-4 py-2.5 text-ink-muted">{{ $item['owner_email'] }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-ink">{{ $item['expires_at'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <p class="text-xs font-medium text-ink-muted">{{ __('Last 10 Pro payments') }}</p>
                <a href="{{ route('admin.payments') }}" wire:navigate class="text-xs font-medium text-ink underline underline-offset-4 hover:text-ink-muted">{{ __('View payments') }}</a>
            </div>
            @if ($pro['recent_payments'] === [])
                <x-ui.text size="sm" class="text-ink-muted">{{ __('No payments yet.') }}</x-ui.text>
            @else
                <div class="overflow-x-auto rounded-xl border border-border-subtle">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                            <tr>
                                <th class="px-4 py-2.5">{{ __('Date') }}</th>
                                <th class="px-4 py-2.5">{{ __('Workspace') }}</th>
                                <th class="px-4 py-2.5">{{ __('Months') }}</th>
                                <th class="px-4 py-2.5">{{ __('Amount') }}</th>
                                <th class="px-4 py-2.5">{{ __('Status') }}</th>
                                <th class="px-4 py-2.5">{{ __('Channel') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            @foreach ($pro['recent_payments'] as $pay)
                                <tr>
                                    <td class="px-4 py-2.5 tabular-nums text-ink-muted">{{ $pay['date'] }}</td>
                                    <td class="px-4 py-2.5 font-medium text-ink">{{ $pay['workspace_name'] }}</td>
                                    <td class="px-4 py-2.5 tabular-nums text-ink">{{ $pay['months'] }}m</td>
                                    <td class="px-4 py-2.5 tabular-nums text-ink">IDR {{ number_format($pay['amount_idr'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-ink">{{ ucfirst($pay['status']) }}</td>
                                    <td class="px-4 py-2.5 text-ink-muted">{{ $pay['channel'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-ui.card>

    <x-ui.card class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <x-ui.heading size="md">{{ __('Feedback') }}</x-ui.heading>
            <p class="mt-0.5 text-sm text-ink-muted">
                {{ __(':bugs open bugs · :features open feature requests', ['bugs' => $feedback['open_bugs'], 'features' => $feedback['open_features']]) }}
            </p>
        </div>

        <x-ui.button :href="route('admin.feedback')" wire:navigate variant="secondary" icon="inbox">
            {{ __('Open Admin → Feedback') }}
        </x-ui.button>
    </x-ui.card>
</div>
