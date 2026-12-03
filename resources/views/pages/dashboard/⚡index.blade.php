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
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component
{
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
     *   due_soon_minor: int,
     *   due_soon_count: int,
     *   outstanding_minor: int,
     *   active_recurring_count: int,
     *   monthly_equivalent_minor: int,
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
            ->get(['id', 'frequency', 'amount_minor']);

        $monthlyEquivalentMinor = 0;
        foreach ($activeRecurring as $purchase) {
            $monthlyEquivalentMinor += $purchase->frequency === 'yearly'
                ? (int) round($purchase->amount_minor / 12)
                : $purchase->amount_minor;
        }

        return [
            'overdue_minor' => $overdueMinor,
            'overdue_count' => $overdueCount,
            'due_soon_minor' => $dueSoonMinor,
            'due_soon_count' => $dueSoonCount,
            'outstanding_minor' => $outstandingMinor,
            'active_recurring_count' => $activeRecurring->count(),
            'monthly_equivalent_minor' => $monthlyEquivalentMinor,
            'currency' => $workspace->currency,
        ];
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
            ->dueBetween($today, $today->addDays(14))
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
            ->where('work_status', '!=', 'completed')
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
        $this->clearComputedCaches();

        $this->dispatch(
            'notify',
            message: __('Charge marked as received.'),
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
        $this->clearComputedCaches();

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    private function clearComputedCaches(): void
    {
        unset(
            $this->metrics,
            $this->overdueCharges,
            $this->comingUpCharges,
            $this->upcomingDeadlines,
            $this->recentActivities,
        );
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6 lg:p-10">
    <header class="flex flex-col gap-1.5 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <x-ui.heading size="xl" level="1">{{ $this->workspace->name }}</x-ui.heading>
            <x-ui.text>{{ __('Here is what needs your attention and what is coming up.') }}</x-ui.text>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button variant="primary" icon="plus" :href="route('purchases.index')" wire:navigate>{{ __('Add purchase') }}</x-ui.button>
        </div>
    </header>

    @if ($this->isEmptyWorkspace)
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.heading size="lg">{{ __('Get started with Hub') }}</x-ui.heading>
            <x-ui.text class="mt-1">{{ __('Complete these three quick steps to start tracking payments.') }}</x-ui.text>

            <div class="mt-5 grid gap-4 md:grid-cols-3">
                <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Step 1') }}</span>
                            @if ($this->hasClients)
                                <x-ui.badge color="green">{{ __('Done') }}</x-ui.badge>
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-zinc-950 dark:text-white">{{ __('Add a client') }}</p>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Save who you work with and their billing email.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('clients.index')" wire:navigate>{{ __('Go to clients') }}</x-ui.button>
                </div>

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Step 2') }}</span>
                            @if ($this->hasPurchases)
                                <x-ui.badge color="green">{{ __('Done') }}</x-ui.badge>
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-zinc-950 dark:text-white">{{ __('Record a purchase') }}</p>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Add a one-time project or recurring retainer.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('purchases.index')" wire:navigate>{{ __('Go to purchases') }}</x-ui.button>
                </div>

                <div class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Step 3') }}</span>
                            @if ($this->workspace->client_reminders_enabled)
                                <x-ui.badge color="green">{{ __('On') }}</x-ui.badge>
                            @endif
                        </div>
                        <p class="mt-2 font-medium text-zinc-950 dark:text-white">{{ __('Turn on client reminders (optional)') }}</p>
                        <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Send gentle due-date reminders automatically.') }}</p>
                    </div>
                    <x-ui.button size="sm" variant="outline" :href="route('settings.reminders')" wire:navigate>{{ __('Reminder settings') }}</x-ui.button>
                </div>
            </div>
        </section>
    @endif

    {{-- Top 4 summary cards --}}
    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" wire:navigate class="group rounded-2xl border border-zinc-200 bg-white p-5 transition-colors hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Overdue') }}</p>
            <p class="mt-2 text-2xl font-semibold {{ $this->metrics['overdue_minor'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-950 dark:text-white' }}">
                <x-ui.money :amount-minor="$this->metrics['overdue_minor']" :currency="$this->metrics['currency']" />
            </p>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                {{ trans_choice('{0} No overdue payments|{1} :count payment|[2,*] :count payments', $this->metrics['overdue_count'], ['count' => $this->metrics['overdue_count']]) }}
            </p>
        </a>

        <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" wire:navigate class="group rounded-2xl border border-zinc-200 bg-white p-5 transition-colors hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Due in next 7 days') }}</p>
            <p class="mt-2 text-2xl font-semibold text-zinc-950 dark:text-white">
                <x-ui.money :amount-minor="$this->metrics['due_soon_minor']" :currency="$this->metrics['currency']" />
            </p>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                {{ trans_choice('{0} None due soon|{1} :count payment|[2,*] :count payments', $this->metrics['due_soon_count'], ['count' => $this->metrics['due_soon_count']]) }}
            </p>
        </a>

        <a href="{{ route('purchases.index', ['filter' => 'unpaid']) }}" wire:navigate class="group rounded-2xl border border-zinc-200 bg-white p-5 transition-colors hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Outstanding (not yet received)') }}</p>
            <p class="mt-2 text-2xl font-semibold text-zinc-950 dark:text-white">
                <x-ui.money :amount-minor="$this->metrics['outstanding_minor']" :currency="$this->metrics['currency']" />
            </p>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Overdue plus due today') }}</p>
        </a>

        <a href="{{ route('purchases.index', ['filter' => 'recurring']) }}" wire:navigate class="group rounded-2xl border border-zinc-200 bg-white p-5 transition-colors hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Active recurring') }}</p>
            <p class="mt-2 text-2xl font-semibold text-zinc-950 dark:text-white">
                <x-ui.money :amount-minor="$this->metrics['monthly_equivalent_minor']" :currency="$this->metrics['currency']" />
            </p>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                {{ $this->metrics['active_recurring_count'] }} {{ __('active') }} · {{ __('≈ per month') }}
            </p>
        </a>
    </section>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Needs attention --}}
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-4">
                <x-ui.heading size="lg">{{ __('Needs attention') }}</x-ui.heading>
                <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" wire:navigate class="text-xs font-medium text-zinc-600 hover:underline dark:text-zinc-400">{{ __('View all') }}</a>
            </div>

            @if ($this->overdueCharges->isEmpty())
                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No overdue payments right now.') }}</p>
            @else
                <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($this->overdueCharges as $charge)
                        <div wire:key="overdue-{{ $charge->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <a href="{{ route('purchases.show', $charge->purchase) }}" wire:navigate class="text-sm font-medium text-zinc-950 hover:underline dark:text-white">
                                    {{ $charge->purchase->title }}
                                </a>
                                <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $charge->purchase->client->displayName() }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-red-600 dark:text-red-400">
                                    {{ Currency::format($charge->amount_minor, $charge->currency) }}
                                </span>
                                <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                    {{ __('Mark received') }}
                                </x-ui.button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Coming up (14 days) --}}
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-4">
                <x-ui.heading size="lg">{{ __('Coming up (14 days)') }}</x-ui.heading>
                <a href="{{ route('purchases.index', ['filter' => 'unpaid']) }}" wire:navigate class="text-xs font-medium text-zinc-600 hover:underline dark:text-zinc-400">{{ __('View all') }}</a>
            </div>

            @if ($this->comingUpCharges->isEmpty())
                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No payments due in the next 14 days.') }}</p>
            @else
                <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($this->comingUpCharges as $charge)
                        <div wire:key="coming-up-{{ $charge->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <a href="{{ route('purchases.show', $charge->purchase) }}" wire:navigate class="text-sm font-medium text-zinc-950 hover:underline dark:text-white">
                                    {{ $charge->purchase->title }}
                                </a>
                                <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $charge->purchase->client->displayName() }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="font-mono text-sm font-medium text-zinc-950 dark:text-white">
                                    {{ Currency::format($charge->amount_minor, $charge->currency) }}
                                </span>
                                <x-ui.button size="sm" variant="outline" wire:click="markPaid('{{ $charge->id }}')">
                                    {{ __('Mark received') }}
                                </x-ui.button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Project deadlines (14 days) --}}
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.heading size="lg">{{ __('Project deadlines (14 days)') }}</x-ui.heading>

            @if ($this->upcomingDeadlines->isEmpty())
                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No upcoming project deadlines.') }}</p>
            @else
                <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($this->upcomingDeadlines as $purchase)
                        <div wire:key="deadline-{{ $purchase->id }}" class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <a href="{{ route('purchases.show', $purchase) }}" wire:navigate class="text-sm font-medium text-zinc-950 hover:underline dark:text-white">
                                    {{ $purchase->title }}
                                </a>
                                <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $purchase->client->displayName() }}
                                </div>
                            </div>
                            <span class="shrink-0 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                {{ $purchase->deadline?->format('M j, Y') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Recent activity --}}
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.heading size="lg">{{ __('Recent activity') }}</x-ui.heading>

            @if ($this->recentActivities->isEmpty())
                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No activity recorded yet.') }}</p>
            @else
                <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                    @foreach ($this->recentActivities as $activity)
                        <li wire:key="recent-activity-{{ $activity->id }}" class="flex items-start justify-between gap-4 py-2.5 text-sm first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <span class="font-medium text-zinc-950 dark:text-white">
                                    {{ str_replace(['.', '_'], ' ', ucfirst($activity->event)) }}
                                </span>
                                @if ($activity->subject instanceof Purchase)
                                    <a href="{{ route('purchases.show', $activity->subject) }}" wire:navigate class="text-zinc-600 hover:underline dark:text-zinc-400">
                                        · {{ $activity->subject->title }}
                                    </a>
                                @endif
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $activity->actor?->name ?? __('System') }}
                                </div>
                            </div>
                            <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $activity->created_at?->diffForHumans() }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
