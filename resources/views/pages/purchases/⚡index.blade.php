<?php

use App\Actions\CreatePurchase;
use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use App\Support\Currency;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Purchases')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $filter = 'all';

    #[Url]
    public string $client = '';

    public int $perPage = 10;

    public bool $showCreateModal = false;

    public bool $creatingInlineClient = false;

    public string $inlineClientName = '';

    public string $inlineClientEmail = '';

    public string $clientId = '';

    public string $catalogItemId = '';

    public string $title = '';

    public string $amount = '0.00';

    public string $type = 'one_time';

    public string $dueDate = '';

    public string $workStatus = 'not_started';

    public string $deadline = '';

    public string $frequency = 'monthly';

    public string $anchorDate = '';

    public string $endDate = '';

    public string $description = '';

    public string $internalNotes = '';

    public bool $clientRemindersEnabled = true;

    public bool $showMoreOptions = false;

    public function mount(): void
    {
        $today = $this->workspace()->today();
        $this->dueDate = $today->addDays(14)->toDateString();
        $this->anchorDate = $today->toDateString();
        $this->amount = '';

        if ($this->client !== '') {
            $matched = Client::query()->whereNull('archived_at')->whereKey($this->client)->first();
            if ($matched !== null) {
                $this->clientId = $matched->id;
                $this->showCreateModal = true;
            }
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCatalogItemId(): void
    {
        if ($this->catalogItemId === '') {
            return;
        }

        $item = CatalogItem::query()->whereNull('archived_at')->find($this->catalogItemId);
        if ($item === null) {
            return;
        }

        $this->title = $item->name;
        $this->description = $item->description ?? '';
        $this->amount = Currency::fromMinor($item->default_price_minor, $this->currency);
        $this->type = $item->default_type;
        if ($item->default_frequency !== null) {
            $this->frequency = $item->default_frequency;
        }
    }

    public function loadMore(): void
    {
        $this->perPage += 10;
    }

    public function startCreating(): void
    {
        $this->dispatch('open-create-purchase', clientId: $this->client !== '' ? $this->client : null);
    }

    public function savePurchase(CreatePurchase $action, PlanEntitlements $entitlements): void
    {
        Gate::authorize('create', Purchase::class);
        $workspace = $this->workspace();

        if (! $entitlements->canCreate($workspace, 'active_purchases')) {
            $limit = $entitlements->limit($workspace, 'active_purchases');
            $this->addError('title', __('You have reached the Free plan limit of :limit active purchases.', ['limit' => $limit]));

            return;
        }

        $validated = $this->validate([
            'clientId' => $this->creatingInlineClient
                ? ['nullable']
                : ['required', 'string', Rule::exists('clients', 'id')->where('workspace_id', $workspace->id)],
            'inlineClientName' => $this->creatingInlineClient ? ['required', 'string', 'max:255'] : ['nullable'],
            'inlineClientEmail' => $this->creatingInlineClient ? ['nullable', 'email', 'max:255'] : ['nullable'],
            'catalogItemId' => ['nullable', 'string', Rule::exists('catalog_items', 'id')->where('workspace_id', $workspace->id)],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,'.Currency::fractionDigits($workspace->currency)],
            'type' => ['required', Rule::in(['one_time', 'recurring'])],
            'dueDate' => ['nullable', 'date'],
            'workStatus' => ['nullable', 'required_if:type,one_time', Rule::in([Purchase::WORK_NOT_STARTED, Purchase::WORK_IN_PROGRESS, Purchase::WORK_DELIVERED])],
            'deadline' => ['nullable', 'date'],
            'frequency' => ['nullable', 'required_if:type,recurring', Rule::in(['monthly', 'yearly'])],
            'anchorDate' => ['nullable', 'required_if:type,recurring', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:anchorDate'],
            'description' => ['nullable', 'string', 'max:5000'],
            'internalNotes' => ['nullable', 'string', 'max:5000'],
            'clientRemindersEnabled' => ['boolean'],
        ]);

        $purchase = $action->handle($workspace, Auth::user(), [
            'client_id' => $this->creatingInlineClient ? null : $validated['clientId'],
            'inline_client' => $this->creatingInlineClient ? [
                'name' => (string) $validated['inlineClientName'],
                'email' => $validated['inlineClientEmail'] ?: null,
            ] : null,
            'catalog_item_id' => $validated['catalogItemId'] ?: null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'type' => $validated['type'],
            'amount_minor' => Currency::toMinor((string) $validated['amount'], $workspace->currency),
            'work_status' => $validated['type'] === 'one_time' ? $validated['workStatus'] : null,
            'due_date' => $validated['type'] === 'one_time' ? $validated['dueDate'] : null,
            'deadline' => $validated['type'] === 'one_time' ? ($validated['deadline'] ?: null) : null,
            'frequency' => $validated['type'] === 'recurring' ? $validated['frequency'] : null,
            'anchor_date' => $validated['type'] === 'recurring' ? $validated['anchorDate'] : null,
            'end_date' => $validated['type'] === 'recurring' ? ($validated['endDate'] ?: null) : null,
            'client_reminders_enabled' => $validated['clientRemindersEnabled'],
            'internal_notes' => $validated['internalNotes'] ?: null,
        ]);

        $this->showCreateModal = false;
        session()->flash('notify', __('Purchase recorded.'));
        $this->redirectRoute('purchases.show', $purchase, navigate: true);
    }

    /**
     * @return LengthAwarePaginator<int, Purchase>
     */
    #[Computed]
    public function purchases(): LengthAwarePaginator
    {
        $workspace = $this->workspace();
        $today = $workspace->today()->toDateString();

        return Purchase::query()
            ->with([
                'client',
                'charges' => fn ($query) => $query->orderBy('sequence'),
            ])
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('title', 'like', $search)
                        ->orWhereHas('client', fn (Builder $q) => $q->where('name', 'like', $search)->orWhere('contact_name', 'like', $search)->orWhere('email', 'like', $search));
                });
            })
            ->when($this->filter === 'unpaid', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->unpaid()->notVoid()))
            ->when($this->filter === 'due_soon', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->dueBetween($today, $workspace->today()->addDays(7))))
            ->when($this->filter === 'overdue', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->overdue($workspace)))
            ->when($this->filter === 'recurring', fn (Builder $query): Builder => $query->where('type', 'recurring'))
            ->when($this->filter === 'one_time', fn (Builder $query): Builder => $query->where('type', 'one_time'))
            ->when($this->filter === 'done', fn (Builder $query): Builder => $query
                ->where('type', 'one_time')
                ->where('work_status', Purchase::WORK_DELIVERED)
                ->whereHas('charges', fn (Builder $q) => $q->paid())
                ->whereDoesntHave('charges', fn (Builder $q) => $q->unpaid()->notVoid()))
            ->when($this->filter === 'awaiting_delivery', fn (Builder $query): Builder => $query
                ->where('type', 'one_time')
                ->where('work_status', '!=', Purchase::WORK_DELIVERED)
                ->whereHas('charges', fn (Builder $q) => $q->awaitingDelivery()))
            ->when($this->filter === 'cancelled', fn (Builder $query): Builder => $query->whereIn('status', ['cancelled', 'ended']))
            ->latest('updated_at')
            ->paginate($this->perPage);
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()->whereNull('archived_at')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, CatalogItem>
     */
    #[Computed]
    public function catalogItems(): Collection
    {
        return CatalogItem::query()->whereNull('archived_at')->orderBy('name')->get();
    }

    #[Computed]
    public function showClientReminderToggle(): bool
    {
        if (! $this->workspace()->client_reminders_enabled) {
            return false;
        }

        if ($this->creatingInlineClient) {
            return trim($this->inlineClientEmail) !== '';
        }

        if ($this->clientId === '') {
            return false;
        }

        $client = $this->clients->firstWhere('id', $this->clientId);

        return $client !== null && filled($client->email);
    }

    #[Computed]
    public function canCreatePurchase(): bool
    {
        return app(PlanEntitlements::class)->canCreate($this->workspace(), 'active_purchases');
    }

    #[Computed]
    public function purchaseLimit(): ?int
    {
        return app(PlanEntitlements::class)->limit($this->workspace(), 'active_purchases');
    }

    #[Computed]
    public function currency(): string
    {
        return $this->workspace()->currency;
    }

    private function resetForm(): void
    {
        $today = $this->workspace()->today();
        $this->reset([
            'creatingInlineClient',
            'inlineClientName',
            'inlineClientEmail',
            'clientId',
            'catalogItemId',
            'title',
            'deadline',
            'endDate',
            'description',
            'internalNotes',
            'showMoreOptions',
        ]);
        $this->amount = '';
        $this->type = 'one_time';
        $this->dueDate = $today->addDays(14)->toDateString();
        $this->workStatus = 'not_started';
        $this->frequency = 'monthly';
        $this->anchorDate = $today->toDateString();
        $this->clientRemindersEnabled = true;
        $this->resetValidation();
    }

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 sm:p-6 lg:gap-6 lg:p-8" x-data="{ searchOpen: @js($search !== '') }">
    <header class="hidden lg:flex lg:items-end lg:justify-between">
        <div class="flex flex-col gap-1">
            <x-ui.heading size="xl" level="1">{{ __('Purchases') }}</x-ui.heading>
            <x-ui.text>{{ __('Track agreements, work progress, expected payments, and payment status.') }}</x-ui.text>
        </div>
        <x-ui.button variant="primary" icon="plus" wire:click="startCreating" :disabled="! $this->canCreatePurchase">{{ __('Add purchase') }}</x-ui.button>
    </header>

    @if (! $this->canCreatePurchase && $this->purchaseLimit !== null)
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ __('You have reached the limit of :limit active purchases. End or cancel completed purchases to record new ones.', ['limit' => $this->purchaseLimit]) }}
            <x-ui.upgrade-contact :workspace="$this->workspace()" class="ml-1" />
        </x-ui.callout>
    @endif

    {{-- Sticky mobile filter chip bar --}}
    <div class="sticky top-14 z-20 -mx-4 flex items-center gap-2 border-b border-border-subtle bg-canvas/95 px-4 py-2.5 backdrop-blur md:hidden">
        <div class="flex flex-1 gap-1.5 overflow-x-auto" role="tablist" aria-label="{{ __('Filter purchases') }}">
            @foreach ([
                'all' => __('All'),
                'unpaid' => __('Unpaid'),
                'due_soon' => __('Due soon'),
                'overdue' => __('Overdue'),
                'recurring' => __('Recurring'),
                'one_time' => __('One-time'),
                'done' => __('Done'),
                'cancelled' => __('Cancelled/Ended'),
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('filter', '{{ $key }}')"
                    @class([
                        'min-h-9 shrink-0 rounded-full px-3.5 text-xs font-medium transition-colors duration-150',
                        'bg-accent text-accent-foreground' => $filter === $key,
                        'border border-border-subtle bg-surface text-ink-muted hover:text-ink' => $filter !== $key,
                    ])
                >{{ $label }}</button>
            @endforeach
        </div>
        <button
            type="button"
            x-on:click="searchOpen = ! searchOpen"
            aria-label="{{ __('Search purchases') }}"
            class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border-subtle bg-surface text-ink-muted hover:text-ink"
        >
            <x-ui.icon name="magnifying-glass" class="text-xs" />
        </button>
    </div>

    <div x-show="searchOpen" x-cloak class="md:hidden">
        <x-ui.input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Search purchases or clients')" />
    </div>

    <x-ui.card :flush="true">
        <div class="hidden flex-col gap-4 border-b border-border-subtle px-6 py-4 md:flex">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-baseline gap-2.5">
                    <x-ui.heading size="lg">{{ __('Purchase list') }}</x-ui.heading>
                    <span class="text-sm tabular-nums text-ink-muted">{{ trans_choice(':count purchase|:count purchases', $this->purchases->total(), ['count' => $this->purchases->total()]) }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Search purchases or clients')" class="w-64" />
                    <x-ui.button variant="primary" icon="plus" class="lg:hidden" wire:click="startCreating" :disabled="! $this->canCreatePurchase">{{ __('Add purchase') }}</x-ui.button>
                </div>
            </div>

            <div class="flex gap-1 overflow-x-auto rounded-lg bg-surface-subtle p-1" role="tablist" aria-label="{{ __('Filter purchases') }}">
                @foreach ([
                    'all' => __('All'),
                    'unpaid' => __('Unpaid'),
                    'due_soon' => __('Due soon'),
                    'overdue' => __('Overdue'),
                    'recurring' => __('Recurring'),
                    'one_time' => __('One-time'),
                    'done' => __('Done'),
                    'cancelled' => __('Cancelled/Ended'),
                ] as $key => $label)
                    <button
                        type="button"
                        wire:click="$set('filter', '{{ $key }}')"
                        @class([
                            'shrink-0 rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150',
                            'bg-surface text-ink shadow-xs' => $filter === $key,
                            'text-ink-muted hover:text-ink' => $filter !== $key,
                        ])
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div wire:loading.delay wire:target="search,filter" class="w-full">
            <x-ui.skeleton-rows :rows="4" />
        </div>

        <div wire:loading.remove.delay wire:target="search,filter">
            @if ($this->purchases->isEmpty())
                <div class="p-4 sm:p-6">
                    <x-ui.empty-state
                        icon="file-lines"
                        :title="$search === '' && $filter === 'all' ? __('Record your first purchase') : __('No purchases found')"
                        :description="$search === '' && $filter === 'all' ? __('Record what a client agreed to buy, then track expected payments and work status here.') : __('Try a different search or filter.')"
                    >
                        @if ($search === '' && $filter === 'all' && $this->canCreatePurchase)
                            <x-ui.button variant="primary" icon="plus" wire:click="startCreating">{{ __('Add purchase') }}</x-ui.button>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Mobile list (< md) --}}
                <div class="divide-y divide-border-subtle md:hidden">
                    @foreach ($this->purchases as $purchase)
                        @php
                            $today = $purchase->workspace->today();
                            $nextUnpaid = $purchase->charges->first(fn ($c) => $c->paid_at === null && $c->voided_at === null);
                            $isDone = $purchase->type === 'one_time'
                                && $purchase->work_status === \App\Models\Purchase::WORK_DELIVERED
                                && $nextUnpaid === null
                                && $purchase->charges->contains(fn ($c) => $c->paid_at !== null);
                            $isDueOnDelivery = $nextUnpaid !== null && $nextUnpaid->due_date === null;
                            $isOverdue = $nextUnpaid !== null && $nextUnpaid->due_date !== null && $nextUnpaid->due_date->lt($today);
                            $isDueToday = $nextUnpaid !== null && $nextUnpaid->due_date !== null && $nextUnpaid->due_date->isSameDay($today);

                            $rowStatus = match (true) {
                                $isDone => 'received',
                                $purchase->status !== 'active' => 'neutral',
                                $isDueOnDelivery => 'neutral',
                                $isOverdue => 'overdue',
                                $isDueToday => 'due_today',
                                $nextUnpaid !== null => 'upcoming',
                                default => 'received',
                            };
                            $rowStatusLabel = match (true) {
                                $isDone => __('Done'),
                                $purchase->status !== 'active' => ucfirst($purchase->status),
                                $isDueOnDelivery => __('Due on delivery'),
                                $isOverdue => __('Overdue'),
                                $isDueToday => __('Due today'),
                                $nextUnpaid !== null => __('Upcoming'),
                                default => __('Active'),
                            };
                            $subtitle = $purchase->client->displayName()
                                .($nextUnpaid ? ' · '.($nextUnpaid->due_date !== null ? __('Due').' '.$nextUnpaid->due_date->format('M j, Y') : __('Due on delivery')) : '');
                        @endphp
                        <x-ui.list-row
                            wire:key="purchase-mobile-{{ $purchase->id }}"
                            :title="$purchase->title"
                            :subtitle="$subtitle"
                            :href="route('purchases.show', $purchase)"
                            :amount-minor="$purchase->amount_minor"
                            :currency="$purchase->currency"
                            :status="$rowStatus"
                            :status-label="$rowStatusLabel"
                        />
                    @endforeach
                </div>

                {{-- Desktop table (md+) --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border-subtle bg-surface-subtle/70 text-xs font-medium text-ink-muted">
                            <tr>
                                <th scope="col" class="px-6 py-3.5">{{ __('Title') }}</th>
                                <th scope="col" class="px-6 py-3.5">{{ __('Client') }}</th>
                                <th scope="col" class="px-6 py-3.5">{{ __('Type') }}</th>
                                <th scope="col" class="px-6 py-3.5">{{ __('Amount') }}</th>
                                <th scope="col" class="px-6 py-3.5">{{ __('Status') }}</th>
                                <th scope="col" class="px-6 py-3.5">{{ __('Next unpaid due') }}</th>
                                <th scope="col" class="px-6 py-3.5 text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            @foreach ($this->purchases as $purchase)
                                @php
                                    $today = $purchase->workspace->today();
                                    $nextUnpaid = $purchase->charges->first(fn ($c) => $c->paid_at === null && $c->voided_at === null);
                                    $isDone = $purchase->type === 'one_time'
                                        && $purchase->work_status === \App\Models\Purchase::WORK_DELIVERED
                                        && $nextUnpaid === null
                                        && $purchase->charges->contains(fn ($c) => $c->paid_at !== null);
                                    $isDueOnDelivery = $nextUnpaid !== null && $nextUnpaid->due_date === null;
                                    $isOverdue = $nextUnpaid !== null && $nextUnpaid->due_date !== null && $nextUnpaid->due_date->lt($today);
                                @endphp
                                <tr wire:key="purchase-{{ $purchase->id }}" class="transition-colors duration-150 hover:bg-surface-subtle/60">
                                    <td class="px-6 py-4">
                                        <a href="{{ route('purchases.show', $purchase) }}" wire:navigate class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                                            {{ $purchase->title }}
                                        </a>
                                    </td>
                                    <td class="px-6 py-4 text-ink-muted">
                                        <a href="{{ route('clients.show', $purchase->client) }}" wire:navigate class="text-ink hover:underline">{{ $purchase->client->displayName() }}</a>
                                    </td>
                                    <td class="px-6 py-4 text-ink-muted">
                                        {{ $purchase->type === 'one_time' ? __('One-time') : __('Recurring (:frequency)', ['frequency' => ucfirst((string) $purchase->frequency)]) }}
                                    </td>
                                    <td class="px-6 py-4 font-medium text-ink tabular-nums">
                                        <x-ui.money :amount-minor="$purchase->amount_minor" :currency="$purchase->currency" />
                                    </td>
                                    <td class="px-6 py-4">
                                        @if ($isDone)
                                            <x-ui.status-pill status="received" :label="__('Done')" />
                                        @elseif ($purchase->status !== 'active')
                                            <x-ui.status-pill status="neutral" :label="ucfirst($purchase->status)" />
                                        @elseif ($purchase->work_status)
                                            <x-ui.status-pill status="upcoming" :label="str_replace('_', ' ', ucfirst($purchase->work_status))" />
                                        @else
                                            <x-ui.status-pill status="received" :label="__('Active')" />
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 tabular-nums">
                                        @if ($nextUnpaid !== null)
                                            @if ($isDueOnDelivery)
                                                <x-ui.status-pill status="neutral" :label="__('Due on delivery')" />
                                            @else
                                                <span class="{{ $isOverdue ? 'font-medium text-status-overdue-text' : 'text-ink-muted' }}">
                                                    {{ $nextUnpaid->due_date->format('M j, Y') }}
                                                </span>
                                                @if ($isOverdue)
                                                    <x-ui.status-pill status="overdue" class="ml-1.5" />
                                                @endif
                                            @endif
                                        @else
                                            <span class="text-ink-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <x-ui.button size="sm" variant="outline" icon="circle-info" :href="route('purchases.show', $purchase)" wire:navigate>{{ __('Details') }}</x-ui.button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($this->purchases->hasMorePages())
                    <div class="border-t border-border-subtle p-4 md:hidden">
                        <x-ui.button variant="outline" class="w-full" wire:click="loadMore">{{ __('Load more') }}</x-ui.button>
                    </div>
                @endif

                @if ($this->purchases->hasPages())
                    <div class="hidden border-t border-border-subtle p-4 md:block">{{ $this->purchases->links() }}</div>
                @endif
            @endif
        </div>
    </x-ui.card>

    <livewire:pages::purchases.create-form :initial-client-id="$client" />
</div>
