<?php

use App\Actions\MarkChargePaid;
use App\Actions\MarkChargeUnpaid;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component
{
    public ?string $justSettledId = null;

    #[Computed]
    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }

    #[Computed]
    public function isEmptyWorkspace(): bool
    {
        return ! Client::query()->exists() && ! Purchase::query()->exists();
    }

    #[Computed]
    public function hasClients(): bool
    {
        return Client::query()->exists();
    }

    #[Computed]
    public function hasPurchases(): bool
    {
        return Purchase::query()->exists();
    }

    /**
     * @return array{
     *   overdue_minor: int,
     *   overdue_count: int,
     *   due_today_minor: int,
     *   due_today_count: int,
     *   due_soon_minor: int,
     *   due_soon_count: int,
     *   outstanding_minor: int,
     *   active_recurring_count: int,
     *   monthly_equivalent_minor: int,
     *   monthly_recurring_by_currency: array<string, int>,
     *   awaiting_delivery_by_currency: array<string, int>,
     *   awaiting_delivery_jobs: int,
     *   currency: string,
     * }
     */
    #[Computed]
    public function metrics(): array
    {
        $workspace = $this->workspace;
        $today = $workspace->today();

        $overdueQuery = Charge::query()->overdue($workspace);
        $overdueMinor = (int) (clone $overdueQuery)->sum('amount_minor');
        $overdueCount = (clone $overdueQuery)->count();

        $dueTodayQuery = Charge::query()
            ->unpaid()
            ->notVoid()
            ->whereDate('due_date', $today->toDateString());
        $dueTodayMinor = (int) (clone $dueTodayQuery)->sum('amount_minor');
        $dueTodayCount = (clone $dueTodayQuery)->count();

        $dueSoonQuery = Charge::query()
            ->unpaid()
            ->notVoid()
            ->dueBetween($today, $today->addDays(7));
        $dueSoonMinor = (int) (clone $dueSoonQuery)->sum('amount_minor');
        $dueSoonCount = (clone $dueSoonQuery)->count();

        $outstandingMinor = (int) Charge::query()
            ->outstanding($workspace)
            ->sum('amount_minor');

        $activeRecurring = Purchase::query()
            ->where('type', 'recurring')
            ->where('status', 'active')
            ->get(['id', 'frequency', 'amount_minor', 'currency']);

        $monthlyEquivalentMinor = 0;
        /** @var array<string, int> $monthlyByCurrency */
        $monthlyByCurrency = [];
        foreach ($activeRecurring as $purchase) {
            $monthlyMinor = $purchase->frequency === 'yearly'
                ? (int) round($purchase->amount_minor / 12)
                : $purchase->amount_minor;
            $monthlyEquivalentMinor += $monthlyMinor;
            $monthlyByCurrency[$purchase->currency] = ($monthlyByCurrency[$purchase->currency] ?? 0) + $monthlyMinor;
        }

        $awaitingDeliveryCharges = Charge::query()
            ->awaitingDelivery()
            ->get(['purchase_id', 'amount_minor', 'currency']);

        /** @var array<string, int> $awaitingByCurrency */
        $awaitingByCurrency = [];
        foreach ($awaitingDeliveryCharges as $charge) {
            $awaitingByCurrency[$charge->currency] = ($awaitingByCurrency[$charge->currency] ?? 0) + $charge->amount_minor;
        }
        $awaitingDeliveryJobs = $awaitingDeliveryCharges->pluck('purchase_id')->unique()->count();

        return [
            'overdue_minor' => $overdueMinor,
            'overdue_count' => $overdueCount,
            'due_today_minor' => $dueTodayMinor,
            'due_today_count' => $dueTodayCount,
            'due_soon_minor' => $dueSoonMinor,
            'due_soon_count' => $dueSoonCount,
            'outstanding_minor' => $outstandingMinor,
            'active_recurring_count' => $activeRecurring->count(),
            'monthly_equivalent_minor' => $monthlyEquivalentMinor,
            'monthly_recurring_by_currency' => $monthlyByCurrency,
            'awaiting_delivery_by_currency' => $awaitingByCurrency,
            'awaiting_delivery_jobs' => $awaitingDeliveryJobs,
            'currency' => $workspace->currency,
        ];
    }

    /**
     * Overdue and due-today charges, oldest first.
     *
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function needsActionCharges(): Collection
    {
        return Charge::query()
            ->with(['purchase.client'])
            ->outstanding($this->workspace)
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(15)
            ->get();
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function overdueCharges(): Collection
    {
        return Charge::query()
            ->with(['purchase.client'])
            ->overdue($this->workspace)
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(15)
            ->get();
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function comingUpCharges(): Collection
    {
        $today = $this->workspace->today();

        return Charge::query()
            ->with(['purchase.client'])
            ->unpaid()
            ->notVoid()
            ->dueBetween($today->addDay(), $today->addDays(14))
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit(15)
            ->get();
    }

    /**
     * @return Collection<int, Purchase>
     */
    #[Computed]
    public function upcomingDeadlines(): Collection
    {
        $horizon = $this->workspace->today()->addDays(14)->toDateString();

        return Purchase::query()
            ->with('client')
            ->where('type', 'one_time')
            ->where('status', 'active')
            ->where('work_status', '!=', Purchase::WORK_DELIVERED)
            ->whereNotNull('deadline')
            ->whereDate('deadline', '<=', $horizon)
            ->orderBy('deadline')
            ->limit(10)
            ->get();
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function recentActivities(): Collection
    {
        return Activity::query()
            ->with(['actor', 'subject'])
            ->where('event', 'not like', 'feedback.%')
            ->where('event', 'not like', 'user.social_%')
            ->latest('created_at')
            ->limit(10)
            ->get();
    }

    public function markPaid(string $chargeId, MarkChargePaid $action): void
    {
        $charge = Charge::query()->with('purchase')->findOrFail($chargeId);
        Gate::authorize('update', $charge->purchase);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->justSettledId = $charge->id;
        $this->clearComputedCaches();

        $this->dispatch(
            'notify',
            message: __('Payment marked as received.'),
            undoLabel: __('Undo'),
            undoComponentId: $this->getId(),
            undoMethod: 'markUnpaid',
            undoParams: [$charge->id],
        );
    }

    public function markUnpaid(string $chargeId, MarkChargeUnpaid $action): void
    {
        $charge = Charge::query()->with('purchase')->findOrFail($chargeId);
        Gate::authorize('update', $charge->purchase);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->justSettledId = null;
        $this->clearComputedCaches();

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    #[On('invoice-number-updated')]
    public function refreshFromInvoiceEditor(): void
    {
        $this->clearComputedCaches();
    }

    private function clearComputedCaches(): void
    {
        unset(
            $this->metrics,
            $this->needsActionCharges,
            $this->overdueCharges,
            $this->comingUpCharges,
            $this->upcomingDeadlines,
            $this->recentActivities,
        );
    }
};
?>

@php
    $todayString = $this->workspace->today()->toDateString();
    $hasOverdue = $this->metrics['overdue_minor'] > 0;
@endphp

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:gap-8 lg:p-8">
    <header class="hidden lg:flex lg:items-end lg:justify-between">
        <div>
            <x-ui.heading size="xl" level="1">{{ $this->workspace->name }}</x-ui.heading>
            <x-ui.text class="mt-1">{{ __('Here is what needs your attention and what is coming up.') }}</x-ui.text>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button variant="primary" icon="plus" :href="route('purchases.index')" wire:navigate>{{ __('Add purchase') }}</x-ui.button>
        </div>
    </header>

    @if ($this->isEmptyWorkspace)
        <x-ui.card>
            <x-ui.heading size="lg">{{ __('Get started with Hub') }}</x-ui.heading>
            <x-ui.text class="mt-1">{{ __('Complete these three quick steps to start tracking payments.') }}</x-ui.text>

            <div class="mt-5 grid gap-4 md:grid-cols-3">
                <div class="flex flex-col justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Step 1') }}</span>
                            @if ($this->hasClients)
                                <x-ui.status-pill status="received" :label="__('Done')" />
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-ink">{{ __('Add a client') }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ __('Save who you work with and their billing email.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('clients.index')" wire:navigate>{{ __('Go to clients') }}</x-ui.button>
                </div>

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Step 2') }}</span>
                            @if ($this->hasPurchases)
                                <x-ui.status-pill status="received" :label="__('Done')" />
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-ink">{{ __('Record a purchase') }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ __('Add a one-time project or recurring retainer.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('purchases.index')" wire:navigate>{{ __('Go to purchases') }}</x-ui.button>
                </div>

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Step 3') }}</span>
                            @if ($this->workspace->client_reminders_enabled)
                                <x-ui.status-pill status="received" :label="__('On')" />
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-ink">{{ __('Turn on client reminders (optional)') }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ __('Send gentle due-date reminders automatically.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('settings.reminders')" wire:navigate>{{ __('Reminder settings') }}</x-ui.button>
                </div>
            </div>
        </x-ui.card>
    @endif

    {{-- Monthly recurring income headline card --}}
    <x-ui.card>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-ink-muted">{{ __('Monthly recurring income') }}</p>
                <div class="mt-1 space-y-0.5">
                    @if ($this->metrics['monthly_recurring_by_currency'] === [])
                        <p class="text-2xl font-bold tracking-tight tabular-nums text-ink">
                            {{ Currency::format(0, $this->metrics['currency']) }}
                        </p>
                    @else
                        @foreach ($this->metrics['monthly_recurring_by_currency'] as $curr => $minor)
                            <p class="text-2xl font-bold tracking-tight tabular-nums text-ink">
                                {{ Currency::format($minor, $curr) }}
                            </p>
                        @endforeach
                    @endif
                </div>
                <p class="mt-1 text-xs text-ink-muted">
                    {{ trans_choice(':count active subscription|:count active subscriptions', $this->metrics['active_recurring_count'], ['count' => $this->metrics['active_recurring_count']]) }}
                </p>
            </div>
            <a href="{{ route('purchases.index', ['filter' => 'recurring']) }}" wire:navigate class="text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                {{ __('View subscriptions') }}
            </a>
        </div>
    </x-ui.card>

    {{-- KPI strip: 2 columns on mobile (Overdue spans 2 when > 0), 4 columns in one row on desktop --}}
    <section aria-label="{{ __('Summary metrics') }}" class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-ui.kpi
            :label="__('Overdue')"
            :amount-minor="$this->metrics['overdue_minor']"
            :currency="$this->metrics['currency']"
            :tone="$hasOverdue ? 'overdue' : 'default'"
            :href="route('purchases.index', ['filter' => 'overdue'])"
            :subline="trans_choice('{0} No overdue payments|{1} :count payment|[2,*] :count payments', $this->metrics['overdue_count'], ['count' => $this->metrics['overdue_count']])"
            @class(['col-span-2 lg:col-span-1' => $hasOverdue])
        />

        <x-ui.kpi
            :label="__('Due today')"
            :amount-minor="$this->metrics['due_today_minor']"
            :currency="$this->metrics['currency']"
            :tone="$this->metrics['due_today_minor'] > 0 ? 'due_today' : 'default'"
            :href="route('purchases.index', ['filter' => 'unpaid'])"
            :subline="trans_choice('{0} None due today|{1} :count payment|[2,*] :count payments', $this->metrics['due_today_count'], ['count' => $this->metrics['due_today_count']])"
        />

        <x-ui.kpi
            :label="__('Next 7 days')"
            :amount-minor="$this->metrics['due_soon_minor']"
            :currency="$this->metrics['currency']"
            :href="route('purchases.index', ['filter' => 'due_soon'])"
            :subline="trans_choice('{0} None due soon|{1} :count payment|[2,*] :count payments', $this->metrics['due_soon_count'], ['count' => $this->metrics['due_soon_count']])"
        />

        <x-ui.kpi
            :label="__('Active recurring')"
            :amount-minor="$this->metrics['monthly_equivalent_minor']"
            :currency="$this->metrics['currency']"
            :href="route('purchases.index', ['filter' => 'recurring'])"
            :subline="$this->metrics['active_recurring_count'].' '.__('active').' · '.__('≈ per month')"
            @class(['col-span-2 lg:col-span-1' => $hasOverdue])
        />
    </section>

    @if ($this->metrics['awaiting_delivery_jobs'] > 0)
        @php
            $awaitingParts = [];
            foreach ($this->metrics['awaiting_delivery_by_currency'] as $curr => $minor) {
                $awaitingParts[] = Currency::format($minor, $curr);
            }
        @endphp
        <div class="flex items-center justify-between gap-3 rounded-xl border border-border-subtle bg-surface-subtle/60 px-4 py-2.5 text-xs text-ink-muted">
            <a href="{{ route('purchases.index', ['filter' => 'awaiting_delivery']) }}" wire:navigate class="hover:text-ink">
                {{ implode(' + ', $awaitingParts) }} {{ __('awaiting delivery') }} · {{ trans_choice(':count job|:count jobs', $this->metrics['awaiting_delivery_jobs'], ['count' => $this->metrics['awaiting_delivery_jobs']]) }}
            </a>
            <a href="{{ route('purchases.index', ['filter' => 'awaiting_delivery']) }}" wire:navigate class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                {{ __('View') }}
            </a>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-12">
        @if ($this->needsActionCharges->isEmpty() && $this->comingUpCharges->isEmpty())
            <x-ui.card :flush="true" class="lg:col-span-12">
                <div class="flex items-center justify-between gap-3 px-4 py-3.5 sm:px-5">
                    <div class="flex items-center gap-3">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-status-received-bg text-status-received-text">
                            <x-ui.icon name="check" class="text-xs" />
                        </span>
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ __('All caught up') }}</p>
                            <p class="text-xs text-ink-muted">{{ __('No overdue, due-today, or upcoming payments in the next 14 days.') }}</p>
                        </div>
                    </div>
                    <a href="{{ route('purchases.index') }}" wire:navigate class="shrink-0 text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                        {{ __('View all') }}
                    </a>
                </div>
            </x-ui.card>
        @else
            {{-- Needs action (Overdue + Due today, oldest first) --}}
            <x-ui.card :flush="true" class="lg:col-span-7">
                <div class="flex items-center justify-between gap-4 border-b border-border-subtle px-4 py-3.5 sm:px-5">
                    <div class="flex items-center gap-2">
                        <x-ui.heading size="lg">{{ __('Needs action') }}</x-ui.heading>
                        @if ($this->needsActionCharges->isNotEmpty())
                            <x-ui.status-pill :status="$hasOverdue ? 'overdue' : 'due_today'" :label="(string) $this->needsActionCharges->count()" />
                        @endif
                    </div>
                    <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" wire:navigate class="text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                        {{ __('View all') }}
                    </a>
                </div>

                @if ($this->needsActionCharges->isEmpty())
                    <div class="flex items-center gap-3 px-4 py-3.5 text-sm text-ink-muted sm:px-5">
                        <x-ui.icon name="check" class="text-xs" />
                        <span>{{ __('No overdue or due-today payments right now.') }}</span>
                    </div>
                @else
                    <div class="divide-y divide-border-subtle">
                        @foreach ($this->needsActionCharges as $charge)
                            @php
                                $isOverdue = $charge->due_date->toDateString() < $todayString;
                            @endphp
                            <x-ui.list-row
                                wire:key="needs-action-{{ $charge->id }}"
                                :title="$charge->purchase->title"
                                :subtitle="$charge->purchase->client->displayName().' · '.__('Due').' '.$charge->due_date->format('M j, Y')"
                                :href="route('purchases.show', $charge->purchase)"
                                :amount-minor="$charge->amount_minor"
                                :currency="$charge->currency"
                                :status="$isOverdue ? 'overdue' : 'due_today'"
                                :settled="$justSettledId === $charge->id"
                            >
                                <x-slot:actions>
                                    <x-ui.invoice-pill
                                        :charge="$charge"
                                        :invoice-reminders-enabled="$this->workspace->invoice_reminders_enabled"
                                        :today="$this->workspace->today()"
                                    />
                                    <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                        {{ __('Mark received') }}
                                    </x-ui.button>
                                </x-slot:actions>
                            </x-ui.list-row>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            {{-- Coming up (next 14 days) --}}
            <x-ui.card :flush="true" class="lg:col-span-5">
                <div class="flex items-center justify-between gap-4 border-b border-border-subtle px-4 py-3.5 sm:px-5">
                    <x-ui.heading size="lg">{{ __('Coming up (14 days)') }}</x-ui.heading>
                    <a href="{{ route('purchases.index', ['filter' => 'unpaid']) }}" wire:navigate class="text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                        {{ __('View all') }}
                    </a>
                </div>

                @if ($this->comingUpCharges->isEmpty())
                    <div class="flex items-center gap-3 px-4 py-3.5 text-sm text-ink-muted sm:px-5">
                        <x-ui.icon name="calendar" class="text-xs" />
                        <span>{{ __('No payments due in the next 14 days.') }}</span>
                    </div>
                @else
                    <div class="divide-y divide-border-subtle">
                        @foreach ($this->comingUpCharges as $charge)
                            <x-ui.list-row
                                wire:key="coming-up-{{ $charge->id }}"
                                :title="$charge->purchase->title"
                                :subtitle="$charge->purchase->client->displayName().' · '.__('Due').' '.$charge->due_date->format('M j, Y')"
                                :href="route('purchases.show', $charge->purchase)"
                                :amount-minor="$charge->amount_minor"
                                :currency="$charge->currency"
                                status="upcoming"
                                :settled="$justSettledId === $charge->id"
                            >
                                <x-slot:actions>
                                    <x-ui.invoice-pill
                                        :charge="$charge"
                                        :invoice-reminders-enabled="$this->workspace->invoice_reminders_enabled"
                                        :today="$this->workspace->today()"
                                    />
                                    <x-ui.button size="sm" variant="outline" wire:click="markPaid('{{ $charge->id }}')">
                                        {{ __('Mark received') }}
                                    </x-ui.button>
                                </x-slot:actions>
                            </x-ui.list-row>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        @endif

        {{-- Project deadlines (14 days) --}}
        <x-ui.card :flush="true" class="lg:col-span-6">
            <div class="flex items-center justify-between gap-4 border-b border-border-subtle px-4 py-3.5 sm:px-5">
                <x-ui.heading size="lg">{{ __('Project deadlines (14 days)') }}</x-ui.heading>
            </div>

            @if ($this->upcomingDeadlines->isEmpty())
                <div class="flex items-center gap-3 px-4 py-3.5 text-sm text-ink-muted sm:px-5">
                    <x-ui.icon name="folder-open" class="text-xs" />
                    <span>{{ __('No upcoming project deadlines.') }}</span>
                </div>
            @else
                <div class="divide-y divide-border-subtle">
                    @foreach ($this->upcomingDeadlines as $purchase)
                        <x-ui.list-row
                            wire:key="deadline-{{ $purchase->id }}"
                            :title="$purchase->title"
                            :subtitle="$purchase->client->displayName()"
                            :href="route('purchases.show', $purchase)"
                            status="neutral"
                            :status-label="$purchase->deadline?->format('M j, Y')"
                        />
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- Recent activity (collapsed behind "Show activity" on mobile) --}}
        <x-ui.card :flush="true" x-data="{ open: false }" class="lg:col-span-6">
            <div class="flex items-center justify-between gap-4 border-b border-border-subtle px-4 py-3.5 sm:px-5">
                <x-ui.heading size="lg">{{ __('Recent activity') }}</x-ui.heading>
                <button
                    type="button"
                    x-on:click="open = ! open"
                    class="inline-flex min-h-9 items-center rounded-lg px-2.5 text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:bg-surface-subtle hover:decoration-ink lg:hidden"
                    x-text="open ? '{{ __('Hide activity') }}' : '{{ __('Show activity') }}'"
                >{{ __('Show activity') }}</button>
            </div>

            <div x-bind:class="open ? 'block' : 'hidden lg:block'">
                @if ($this->recentActivities->isEmpty())
                    <p class="p-4 text-sm text-ink-muted sm:p-5">{{ __('No activity recorded yet.') }}</p>
                @else
                    <ul class="divide-y divide-border-subtle">
                        @foreach ($this->recentActivities as $activity)
                            <li wire:key="recent-activity-{{ $activity->id }}" class="flex items-start justify-between gap-4 px-4 py-3 text-sm sm:px-5">
                                <div class="min-w-0">
                                    <span class="font-medium text-ink">
                                        {{ $activity->label() }}
                                    </span>
                                    @if ($activity->subject instanceof Purchase)
                                        <a href="{{ route('purchases.show', $activity->subject) }}" wire:navigate class="text-ink-muted hover:text-accent hover:underline">
                                            · {{ $activity->subject->title }}
                                        </a>
                                    @endif
                                    <div class="mt-0.5 text-xs text-ink-muted">
                                        {{ $activity->actor?->name ?? __('System') }}
                                    </div>
                                </div>
                                <span class="shrink-0 text-xs text-ink-muted tabular-nums">
                                    {{ $activity->created_at?->diffForHumans() }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </x-ui.card>
    </div>

    <livewire:pages::charges.invoice-number-editor />
</div>
