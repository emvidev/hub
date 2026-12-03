<?php

use App\Actions\MarkChargePaid;
use App\Actions\MarkChargeUnpaid;
use App\Actions\ToggleArchive;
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

new #[Title('Client details')] class extends Component
{
    public Client $client;

    public function mount(Client $client): void
    {
        Gate::authorize('view', $client);
        $this->client = $client;
    }

    public function toggleArchive(ToggleArchive $toggleArchive): void
    {
        Gate::authorize('update', $this->client);

        $result = $toggleArchive->handle($this->client, $this->workspace());
        $this->client->refresh();

        $this->dispatch('notify', message: $result === 'restored' ? __('Client restored.') : __('Client archived.'));
    }

    public function markPaid(string $chargeId, MarkChargePaid $action): void
    {
        Gate::authorize('update', $this->client);

        $charge = $this->client->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        unset($this->totals, $this->charges, $this->purchases);

        $this->dispatch('notify', message: __('Charge marked as received.'));
    }

    public function markUnpaid(string $chargeId, MarkChargeUnpaid $action): void
    {
        Gate::authorize('update', $this->client);

        $charge = $this->client->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        unset($this->totals, $this->charges, $this->purchases);

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    /**
     * @return Collection<int, Purchase>
     */
    #[Computed]
    public function purchases(): Collection
    {
        return $this->client->purchases()
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function charges(): Collection
    {
        return $this->client->charges()
            ->with('purchase')
            ->orderByDesc('charges.due_date')
            ->orderByDesc('charges.id')
            ->get();
    }

    /**
     * @return array{outstanding_minor: int, overdue_minor: int, currency: string}
     */
    #[Computed]
    public function totals(): array
    {
        $workspace = $this->workspace();
        $today = $workspace->today()->toDateString();

        $outstanding = (int) $this->client->charges()
            ->outstanding($workspace)
            ->sum('charges.amount_minor');

        $overdue = (int) $this->client->charges()
            ->overdue($workspace)
            ->sum('charges.amount_minor');

        return [
            'outstanding_minor' => $outstanding,
            'overdue_minor' => $overdue,
            'currency' => $workspace->currency,
        ];
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6 lg:p-10">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
            <a href="{{ route('clients.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-zinc-600 transition-colors duration-150 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white">
                <x-ui.icon name="arrow-left" />
                <span>{{ __('Back to clients') }}</span>
            </a>
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.heading size="xl" level="1">{{ $client->name }}</x-ui.heading>
                <x-ui.badge :color="$client->archived_at === null ? 'green' : 'zinc'">{{ $client->archived_at === null ? __('Active') : __('Archived') }}</x-ui.badge>
            </div>
            @if ($client->company_name)
                <x-ui.text>{{ $client->company_name }}</x-ui.text>
            @endif
        </div>

        <div class="flex items-center gap-2">
            <x-ui.button
                variant="outline"
                icon="archive"
                x-on:click="$dispatch('confirm-action', {
                    title: @js($client->archived_at === null ? __('Archive client') : __('Restore client')),
                    message: @js($client->archived_at === null ? __('Archive :name? They will be hidden from pickers and will not receive reminders.', ['name' => $client->name]) : __('Restore :name to active clients?', ['name' => $client->name])),
                    confirmLabel: @js($client->archived_at === null ? __('Archive') : __('Restore')),
                    variant: @js($client->archived_at === null ? 'danger' : 'primary'),
                    componentId: $wire.__instance.id,
                    method: 'toggleArchive'
                })"
            >{{ $client->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>
            <x-ui.button variant="primary" icon="plus" x-on:click="$dispatch('open-create-purchase')">{{ __('New purchase for this client') }}</x-ui.button>
        </div>
    </div>

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    @if ($client->email_bounced_at !== null)
        <x-ui.callout color="red" :heading="__('Email bounced')">
            {{ __('Reminders to this client are paused because their email bounced. Update the email address to resume them.') }}
        </x-ui.callout>
    @endif

    <section class="grid divide-y divide-zinc-200 overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-2 sm:divide-x sm:divide-y-0">
        <div class="p-5">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Outstanding (not yet received)') }}</p>
            <p class="mt-2 text-2xl font-semibold text-zinc-950 dark:text-white"><x-ui.money :amount-minor="$this->totals['outstanding_minor']" :currency="$this->totals['currency']" /></p>
        </div>
        <div class="p-5">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Overdue') }}</p>
            <p class="mt-2 text-2xl font-semibold {{ $this->totals['overdue_minor'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-zinc-950 dark:text-white' }}">
                <x-ui.money :amount-minor="$this->totals['overdue_minor']" :currency="$this->totals['currency']" />
            </p>
        </div>
    </section>

    <div class="grid gap-6 lg:grid-cols-12">
        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900 lg:col-span-4">
            <x-ui.heading size="lg">{{ __('Contact details') }}</x-ui.heading>
            <dl class="mt-4 space-y-4 text-sm">
                <div>
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</dt>
                    <dd class="mt-1 flex flex-wrap items-center gap-2 text-zinc-950 dark:text-white">
                        <span>{{ $client->email ?: '—' }}</span>
                        @if ($client->email_bounced_at !== null)
                            <x-ui.badge color="red">{{ __('Email bounced') }}</x-ui.badge>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Phone') }}</dt>
                    <dd class="mt-1 tabular-nums text-zinc-950 dark:text-white">{{ $client->phone ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Address') }}</dt>
                    <dd class="mt-1 whitespace-pre-line text-zinc-950 dark:text-white">{{ $client->address ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Reminders') }}</dt>
                    <dd class="mt-1 text-zinc-950 dark:text-white">{{ $client->reminders_enabled ? __('Enabled') : __('Disabled') }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Internal notes') }}</dt>
                    <dd class="mt-1 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $client->notes ?: '—' }}</dd>
                </div>
            </dl>
        </section>

        <div class="flex flex-col gap-6 lg:col-span-8">
            <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-4">
                    <x-ui.heading size="lg">{{ __('Purchases') }}</x-ui.heading>
                    <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $this->purchases->count() }} {{ __('total') }}</span>
                </div>

                @if ($this->purchases->isEmpty())
                    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No purchases yet for this client.') }}</p>
                @else
                    <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->purchases as $purchase)
                            @php
                                $statusColor = match ($purchase->status) {
                                    'active' => 'green',
                                    'paused' => 'amber',
                                    'cancelled' => 'red',
                                    default => 'zinc',
                                };
                            @endphp
                            <div wire:key="client-purchase-{{ $purchase->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <a href="{{ route('purchases.show', $purchase) }}" wire:navigate class="font-medium text-zinc-950 hover:underline dark:text-white">
                                        {{ $purchase->title }}
                                    </a>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span>{{ $purchase->type === 'recurring' ? ucfirst($purchase->frequency ?? 'recurring') : __('One-time') }}</span>
                                        <span>·</span>
                                        <span class="font-mono">{{ Currency::format($purchase->amount_minor, $purchase->currency) }}</span>
                                    </div>
                                </div>
                                <x-ui.badge :color="$statusColor">{{ ucfirst($purchase->status) }}</x-ui.badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.heading size="lg">{{ __('Payments history') }}</x-ui.heading>

                @if ($this->charges->isEmpty())
                    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No charges recorded for this client yet.') }}</p>
                @else
                    @php $today = $this->workspace()->today()->toDateString(); @endphp
                    <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->charges as $charge)
                            @php
                                $isPaid = $charge->paid_at !== null;
                                $isVoided = $charge->voided_at !== null;
                                $isOverdue = ! $isPaid && ! $isVoided && $charge->due_date->toDateString() < $today;
                            @endphp
                            <div wire:key="client-charge-{{ $charge->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ route('purchases.show', $charge->purchase) }}" wire:navigate class="text-sm font-medium text-zinc-950 hover:underline dark:text-white">
                                            {{ $charge->purchase->title }}
                                        </a>
                                        @if ($isPaid)
                                            <x-ui.badge color="green">{{ __('Paid') }}</x-ui.badge>
                                        @elseif ($isVoided)
                                            <x-ui.badge color="zinc">{{ __('Voided') }}</x-ui.badge>
                                        @elseif ($isOverdue)
                                            <x-ui.badge color="red">{{ __('Overdue') }}</x-ui.badge>
                                        @else
                                            <x-ui.badge color="amber">{{ __('Unpaid') }}</x-ui.badge>
                                        @endif
                                    </div>
                                    <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                                        @if ($isPaid && $charge->paid_at)
                                            · {{ __('Paid') }} {{ $charge->paid_at->format('M j, Y') }}
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center gap-3">
                                    <span class="font-mono text-sm font-medium text-zinc-950 dark:text-white">
                                        {{ Currency::format($charge->amount_minor, $charge->currency) }}
                                    </span>

                                    @if ($isPaid)
                                        <x-ui.button
                                            size="sm"
                                            variant="ghost"
                                            :data-confirm="\Illuminate\Support\Js::from([
                                                'title' => __('Mark payment unpaid'),
                                                'message' => __('Mark this payment as unpaid? It will become open again and may trigger overdue reminders if past due.'),
                                                'confirmLabel' => __('Mark unpaid'),
                                                'variant' => 'danger',
                                                'componentId' => $this->getId(),
                                                'method' => 'markUnpaid',
                                                'params' => [$charge->id],
                                            ])"
                                            x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                        >
                                            {{ __('Undo') }}
                                        </x-ui.button>
                                    @elseif (! $isVoided)
                                        <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                            {{ __('Mark received') }}
                                        </x-ui.button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>

    <livewire:pages::purchases.create-form :locked-client-id="$client->id" />
</div>
