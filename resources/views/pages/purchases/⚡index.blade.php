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
        $this->amount = Currency::fromMinor(0, $this->currency);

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

    public function startCreating(): void
    {
        $this->resetForm();
        $this->showCreateModal = true;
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
            'dueDate' => ['nullable', 'required_if:type,one_time', 'date'],
            'workStatus' => ['nullable', 'required_if:type,one_time', Rule::in(['not_started', 'in_progress', 'completed'])],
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
                        ->orWhereHas('client', fn (Builder $q) => $q->where('name', 'like', $search)->orWhere('company_name', 'like', $search));
                });
            })
            ->when($this->filter === 'unpaid', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->unpaid()->notVoid()))
            ->when($this->filter === 'due_soon', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->dueBetween($today, $workspace->today()->addDays(7))))
            ->when($this->filter === 'overdue', fn (Builder $query): Builder => $query->whereHas('charges', fn (Builder $q) => $q->overdue($workspace)))
            ->when($this->filter === 'recurring', fn (Builder $query): Builder => $query->where('type', 'recurring'))
            ->when($this->filter === 'one_time', fn (Builder $query): Builder => $query->where('type', 'one_time'))
            ->when($this->filter === 'done', fn (Builder $query): Builder => $query
                ->where('type', 'one_time')
                ->where('work_status', 'completed')
                ->whereHas('charges', fn (Builder $q) => $q->paid())
                ->whereDoesntHave('charges', fn (Builder $q) => $q->unpaid()->notVoid()))
            ->when($this->filter === 'cancelled', fn (Builder $query): Builder => $query->whereIn('status', ['cancelled', 'ended']))
            ->latest('updated_at')
            ->paginate(10);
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
        $this->amount = Currency::fromMinor(0, $this->currency);
        $this->type = 'one_time';
        $this->dueDate = $today->addDays(14)->toDateString();
        $this->workStatus = 'not_started';
        $this->frequency = 'monthly';
        $this->anchorDate = $today->toDateString();
        $this->clientRemindersEnabled = true;
        $this->resetValidation();
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6 lg:p-10">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1.5">
            <x-ui.heading size="xl" level="1">{{ __('Purchases') }}</x-ui.heading>
            <x-ui.text>{{ __('Track agreements, work progress, expected payments, and payment status.') }}</x-ui.text>
        </div>
        <x-ui.button variant="primary" icon="plus" wire:click="startCreating" :disabled="! $this->canCreatePurchase">{{ __('Add purchase') }}</x-ui.button>
    </header>

    @if (! $this->canCreatePurchase && $this->purchaseLimit !== null)
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ __('You have reached the limit of :limit active purchases. End or cancel completed purchases to record new ones.', ['limit' => $this->purchaseLimit]) }}
        </x-ui.callout>
    @endif

    <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-baseline gap-2.5">
                    <x-ui.heading size="lg">{{ __('Purchase list') }}</x-ui.heading>
                    <span class="text-sm tabular-nums text-zinc-500 dark:text-zinc-400">{{ trans_choice(':count purchase|:count purchases', $this->purchases->total(), ['count' => $this->purchases->total()]) }}</span>
                </div>
                <x-ui.input wire:model.live.debounce.300ms="search" icon="search" :placeholder="__('Search purchases or clients')" class="w-full sm:w-64" />
            </div>

            <div class="flex gap-1 overflow-x-auto rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Filter purchases') }}">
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
                            'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $filter === $key,
                            'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $filter !== $key,
                        ])
                    >{{ $label }}</button>
                @endforeach
            </div>
        </div>

        @if ($this->purchases->isEmpty())
            <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <div class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"><x-ui.icon name="file-lines" /></div>
                <x-ui.heading size="lg">{{ $search === '' && $filter === 'all' ? __('Record your first purchase') : __('No purchases found') }}</x-ui.heading>
                <x-ui.text class="max-w-md">{{ $search === '' && $filter === 'all' ? __('Record what a client agreed to buy, then track expected payments and work status here.') : __('Try a different search or filter.') }}</x-ui.text>
                @if ($search === '' && $filter === 'all' && $this->canCreatePurchase)
                    <x-ui.button variant="primary" icon="plus" class="mt-2" wire:click="startCreating">{{ __('Add purchase') }}</x-ui.button>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-400">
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
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->purchases as $purchase)
                            @php
                                $today = $purchase->workspace->today();
                                $nextUnpaid = $purchase->charges->first(fn ($c) => $c->paid_at === null && $c->voided_at === null);
                                $isDone = $purchase->type === 'one_time'
                                    && $purchase->work_status === 'completed'
                                    && $nextUnpaid === null
                                    && $purchase->charges->contains(fn ($c) => $c->paid_at !== null);
                                $isOverdue = $nextUnpaid !== null && $nextUnpaid->due_date->lt($today);
                            @endphp
                            <tr wire:key="purchase-{{ $purchase->id }}" class="transition-colors duration-150 hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="px-6 py-4">
                                    <a href="{{ route('purchases.show', $purchase) }}" wire:navigate class="font-medium text-zinc-950 transition-colors duration-150 hover:text-indigo-600 dark:text-white dark:hover:text-indigo-400">
                                        {{ $purchase->title }}
                                    </a>
                                </td>
                                <td class="px-6 py-4 text-zinc-700 dark:text-zinc-300">
                                    <a href="{{ route('clients.show', $purchase->client) }}" wire:navigate class="hover:underline">{{ $purchase->client->company_name ?: $purchase->client->name }}</a>
                                </td>
                                <td class="px-6 py-4 text-zinc-600 dark:text-zinc-300">
                                    {{ $purchase->type === 'one_time' ? __('One-time') : __('Recurring (:frequency)', ['frequency' => ucfirst((string) $purchase->frequency)]) }}
                                </td>
                                <td class="px-6 py-4 font-medium text-zinc-950 dark:text-white">
                                    <x-ui.money :amount-minor="$purchase->amount_minor" :currency="$purchase->currency" />
                                </td>
                                <td class="px-6 py-4">
                                    @if ($isDone)
                                        <x-ui.badge color="green">{{ __('Done') }}</x-ui.badge>
                                    @elseif ($purchase->status !== 'active')
                                        <x-ui.badge color="zinc">{{ ucfirst($purchase->status) }}</x-ui.badge>
                                    @elseif ($purchase->work_status)
                                        <x-ui.badge color="blue">{{ str_replace('_', ' ', ucfirst($purchase->work_status)) }}</x-ui.badge>
                                    @else
                                        <x-ui.badge color="green">{{ __('Active') }}</x-ui.badge>
                                    @endif
                                </td>
                                <td class="px-6 py-4 tabular-nums">
                                    @if ($nextUnpaid !== null)
                                        <span class="{{ $isOverdue ? 'font-medium text-red-600 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-300' }}">
                                            {{ $nextUnpaid->due_date->format('M j, Y') }}
                                        </span>
                                        @if ($isOverdue)
                                            <x-ui.badge color="red" class="ml-1.5">{{ __('Overdue') }}</x-ui.badge>
                                        @endif
                                    @else
                                        <span class="text-zinc-400">—</span>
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
            @if ($this->purchases->hasPages())
                <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">{{ $this->purchases->links() }}</div>
            @endif
        @endif
    </section>

    <x-ui.modal wire:model="showCreateModal" :flush="true" class="max-w-2xl">
        <form wire:submit="savePurchase" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ __('Add purchase') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Record an agreement once. Hub tracks its expected payments and due dates.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Client') }}</span>
                        <button type="button" wire:click="$toggle('creatingInlineClient')" class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                            {{ $creatingInlineClient ? __('Choose existing client') : __('+ New client') }}
                        </button>
                    </div>

                    @if ($creatingInlineClient)
                        <div class="grid gap-3 rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 sm:grid-cols-2 dark:border-zinc-800 dark:bg-zinc-800/40">
                            <x-ui.input name="inlineClientName" wire:model="inlineClientName" :label="__('Client name')" required />
                            <x-ui.input name="inlineClientEmail" wire:model="inlineClientEmail" type="email" :label="__('Email (optional)')" />
                        </div>
                    @else
                        <x-ui.select name="clientId" wire:model.live="clientId" :searchable="true" required>
                            <option value="">{{ __('Choose a client') }}</option>
                            @foreach ($this->clients as $clientOption)
                                <option value="{{ $clientOption->id }}">{{ $clientOption->company_name ? $clientOption->name.' ('.$clientOption->company_name.')' : $clientOption->name }}</option>
                            @endforeach
                        </x-ui.select>
                    @endif
                </div>

                <x-ui.select name="catalogItemId" wire:model.live="catalogItemId" :label="__('Catalog item (optional)')" :searchable="true">
                    <option value="">{{ __('Custom purchase') }}</option>
                    @foreach ($this->catalogItems as $itemOption)
                        <option value="{{ $itemOption->id }}">{{ $itemOption->name }}</option>
                    @endforeach
                </x-ui.select>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="title" wire:model="title" :label="__('Title')" placeholder="Website Redesign" required />
                    <x-ui.input name="amount" wire:model="amount" :label="__('Amount (:currency)', ['currency' => $this->currency])" type="number" min="0" max="9999999999" :step="\App\Support\Currency::step($this->currency)" required />
                </div>

                <div class="grid gap-2">
                    <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Type') }}</span>
                    <div class="inline-flex w-fit rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="radiogroup">
                        @foreach (['one_time' => __('One-time'), 'recurring' => __('Recurring')] as $typeKey => $typeLabel)
                            <button
                                type="button"
                                wire:click="$set('type', '{{ $typeKey }}')"
                                @class([
                                    'rounded-md px-4 py-1.5 text-xs font-medium transition-colors duration-150',
                                    'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $type === $typeKey,
                                    'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $type !== $typeKey,
                                ])
                            >{{ $typeLabel }}</button>
                        @endforeach
                    </div>
                </div>

                @if ($type === 'one_time')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.date-picker name="dueDate" wire:model="dueDate" :label="__('Payment due date')" required />
                        <x-ui.select name="workStatus" wire:model="workStatus" :label="__('Work status')">
                            <option value="not_started">{{ __('Not started') }}</option>
                            <option value="in_progress">{{ __('In progress') }}</option>
                            <option value="completed">{{ __('Completed') }}</option>
                        </x-ui.select>
                    </div>
                @else
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-ui.select name="frequency" wire:model="frequency" :label="__('Frequency')">
                            <option value="monthly">{{ __('Monthly') }}</option>
                            <option value="yearly">{{ __('Yearly') }}</option>
                        </x-ui.select>
                        <x-ui.date-picker name="anchorDate" wire:model="anchorDate" :label="__('First payment date')" required />
                        <x-ui.date-picker name="endDate" wire:model="endDate" :label="__('End date (optional)')" />
                    </div>
                @endif

                <div class="border-t border-zinc-200 pt-3 dark:border-zinc-800">
                    <button type="button" wire:click="$toggle('showMoreOptions')" class="inline-flex items-center gap-2 text-xs font-medium text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white">
                        <x-ui.icon name="chevron-down" class="transition-transform duration-150 {{ $showMoreOptions ? 'rotate-180' : '' }}" />
                        <span>{{ __('More options') }}</span>
                    </button>

                    @if ($showMoreOptions)
                        <div class="mt-4 space-y-4">
                            @if ($type === 'one_time')
                                <x-ui.date-picker name="deadline" wire:model="deadline" :label="__('Project deadline (optional)')" />
                            @endif
                            <x-ui.textarea name="description" wire:model="description" :label="__('Description')" rows="2" />
                            <x-ui.textarea name="internalNotes" wire:model="internalNotes" :label="__('Internal notes')" rows="2" />
                            @if ($this->showClientReminderToggle)
                                <x-ui.switch wire:model="clientRemindersEnabled" :label="__('Send this client email reminders')" :description="__('Clients only receive reminders when workspace client reminders are turned on.')" />
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.button type="button" variant="ghost" icon="xmark" wire:click="$set('showCreateModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save purchase') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
