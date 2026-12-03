<?php

use App\Actions\ToggleArchive;
use App\Models\Client;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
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

    /**
     * @return array{outstanding_minor: int, overdue_minor: int, currency: string}
     */
    #[Computed]
    public function totals(): array
    {
        $workspace = $this->workspace();
        $today = $workspace->today()->toDateString();

        $outstanding = (int) $this->client->charges()
            ->whereNull('charges.paid_at')
            ->whereNull('charges.voided_at')
            ->sum('charges.amount_minor');

        $overdue = (int) $this->client->charges()
            ->whereNull('charges.paid_at')
            ->whereNull('charges.voided_at')
            ->whereDate('charges.due_date', '<', $today)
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
            <x-ui.button variant="primary" icon="plus" disabled>{{ __('New purchase for this client') }}</x-ui.button>
        </div>
    </div>

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
        </x-ui.callout>
    @enderror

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
                    <dd class="mt-1 text-zinc-950 dark:text-white">{{ $client->email ?: '—' }}</dd>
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
                <x-ui.heading size="lg">{{ __('Purchases') }}</x-ui.heading>
                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Purchase list for this client will be connected in Phase 3.') }}</p>
            </section>

            <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.heading size="lg">{{ __('Payments history') }}</x-ui.heading>
                <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">{{ __('All charges across purchases will appear here in Phase 3.') }}</p>
            </section>
        </div>
    </div>
</div>
