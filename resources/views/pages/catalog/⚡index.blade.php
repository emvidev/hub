<?php

use App\Actions\ToggleArchive;
use App\Models\CatalogItem;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use App\Support\Currency;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Catalog')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    public int $perPage = 10;

    public bool $showItemModal = false;

    public ?string $editingItemId = null;

    public string $name = '';

    public string $description = '';

    public string $defaultPrice = '0.00';

    public string $defaultType = 'one_time';

    public string $defaultFrequency = 'monthly';

    public function loadMore(): void
    {
        $this->perPage += 10;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function startCreating(): void
    {
        $this->resetForm();
        $this->showItemModal = true;
    }

    public function editItem(string $itemId): void
    {
        $item = CatalogItem::query()->findOrFail($itemId);
        Gate::authorize('update', $item);

        $this->editingItemId = $item->id;
        $this->name = $item->name;
        $this->description = $item->description ?? '';
        $this->defaultPrice = Currency::fromMinor($item->default_price_minor, $this->currency);
        $this->defaultType = $item->default_type;
        $this->defaultFrequency = $item->default_frequency ?? 'monthly';
        $this->showItemModal = true;
    }

    public function saveItem(PlanEntitlements $entitlements): void
    {
        $workspace = $this->workspace();

        if ($this->editingItemId === null && ! $entitlements->canCreate($workspace, 'catalog_items')) {
            $limit = $entitlements->limit($workspace, 'catalog_items');
            $this->addError('name', __('You have reached the Free plan limit of :limit active catalog items.', ['limit' => $limit]));

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'defaultPrice' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,'.Currency::fractionDigits($workspace->currency)],
            'defaultType' => ['required', Rule::in(['one_time', 'recurring'])],
            'defaultFrequency' => ['nullable', 'required_if:defaultType,recurring', Rule::in(['monthly', 'yearly'])],
        ]);

        $data = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?: null,
            'default_price_minor' => Currency::toMinor((string) $validated['defaultPrice'], $workspace->currency),
            'default_type' => $validated['defaultType'],
            'default_frequency' => $validated['defaultType'] === 'recurring' ? $validated['defaultFrequency'] : null,
        ];

        if ($this->editingItemId === null) {
            Gate::authorize('create', CatalogItem::class);
            CatalogItem::query()->create($data);
            $message = __('Catalog item added.');
        } else {
            $item = CatalogItem::query()->findOrFail($this->editingItemId);
            Gate::authorize('update', $item);
            $item->update($data);
            $message = __('Catalog item updated.');
        }

        $this->showItemModal = false;
        $this->resetForm();
        unset($this->items, $this->canCreateItem);

        $this->dispatch('notify', message: $message);
    }

    public function toggleArchive(string $itemId, ToggleArchive $toggleArchive): void
    {
        $item = CatalogItem::query()->findOrFail($itemId);
        Gate::authorize('update', $item);

        $result = $toggleArchive->handle($item, $this->workspace());
        unset($this->items, $this->canCreateItem);

        $this->dispatch('notify', message: $result === 'restored' ? __('Catalog item restored.') : __('Catalog item archived.'));
    }

    /**
     * @return LengthAwarePaginator<int, CatalogItem>
     */
    #[Computed]
    public function items(): LengthAwarePaginator
    {
        return CatalogItem::query()
            ->when($this->status === 'active', fn (Builder $query): Builder => $query->whereNull('archived_at'))
            ->when($this->status === 'archived', fn (Builder $query): Builder => $query->whereNotNull('archived_at'))
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('description', 'like', $search);
                });
            })
            ->orderBy('name')
            ->paginate($this->perPage);
    }

    #[Computed]
    public function canCreateItem(): bool
    {
        return app(PlanEntitlements::class)->canCreate($this->workspace(), 'catalog_items');
    }

    #[Computed]
    public function itemLimit(): ?int
    {
        return app(PlanEntitlements::class)->limit($this->workspace(), 'catalog_items');
    }

    #[Computed]
    public function currency(): string
    {
        return $this->workspace()->currency;
    }

    private function resetForm(): void
    {
        $this->reset(['editingItemId', 'name', 'description']);
        $this->defaultPrice = '';
        $this->defaultType = 'one_time';
        $this->defaultFrequency = 'monthly';
        $this->resetValidation();
    }

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 sm:p-6 lg:gap-6 lg:p-8" x-data="{ searchOpen: @js($search !== '') }">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="hidden flex-col gap-1 lg:flex">
            <x-ui.heading size="xl" level="1">{{ __('Catalog') }}</x-ui.heading>
            <x-ui.text>{{ __('Save reusable products and services with default pricing and billing type.') }}</x-ui.text>
        </div>

        <div class="lg:ml-auto">
            <x-ui.button variant="primary" icon="plus" wire:click="startCreating" :disabled="! $this->canCreateItem">{{ __('Add catalog item') }}</x-ui.button>
        </div>
    </header>

    @if (! $this->canCreateItem && $this->itemLimit !== null)
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ __('You have reached the limit of :limit active catalog items. Archive unused items to add new ones.', ['limit' => $this->itemLimit]) }}
            <x-ui.upgrade-contact :workspace="$this->workspace()" class="ml-1" />
        </x-ui.callout>
    @endif

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
            <x-ui.upgrade-contact :workspace="$this->workspace()" class="ml-1" />
        </x-ui.callout>
    @enderror

    {{-- Sticky mobile filter chip bar --}}
    <div class="sticky top-14 z-20 -mx-4 flex items-center gap-2 border-b border-border-subtle bg-canvas/95 px-4 py-2.5 backdrop-blur md:hidden">
        <div class="flex flex-1 gap-1.5 overflow-x-auto" role="tablist" aria-label="{{ __('Filter catalog status') }}">
            @foreach (['active' => __('Active'), 'archived' => __('Archived')] as $key => $label)
                <button
                    type="button"
                    wire:click="$set('status', '{{ $key }}')"
                    @class([
                        'min-h-9 shrink-0 rounded-full px-3.5 text-xs font-medium transition-colors duration-150',
                        'bg-accent text-accent-foreground' => $status === $key,
                        'border border-border-subtle bg-surface text-ink-muted hover:text-ink' => $status !== $key,
                    ])
                >{{ $label }}</button>
            @endforeach
        </div>
        <button
            type="button"
            x-on:click="searchOpen = ! searchOpen"
            aria-label="{{ __('Search catalog') }}"
            class="flex size-9 shrink-0 items-center justify-center rounded-full border border-border-subtle bg-surface text-ink-muted hover:text-ink"
        >
            <x-ui.icon name="magnifying-glass" class="text-xs" />
        </button>
    </div>

    <div x-show="searchOpen" x-cloak class="md:hidden">
        <x-ui.input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search catalog')" />
    </div>

    <x-ui.card :flush="true">
        <div class="hidden flex-col gap-4 border-b border-border-subtle px-6 py-4 md:flex lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-baseline gap-2.5">
                <x-ui.heading size="lg">{{ __('Products and services') }}</x-ui.heading>
                <span class="text-sm tabular-nums text-ink-muted">{{ trans_choice(':count item|:count items', $this->items->total(), ['count' => $this->items->total()]) }}</span>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-ui.input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search catalog')" class="w-full sm:w-64" />
                <div class="inline-flex rounded-lg bg-surface-subtle p-1" role="tablist" aria-label="{{ __('Filter catalog status') }}">
                    @foreach (['active' => __('Active'), 'archived' => __('Archived')] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('status', '{{ $key }}')"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150',
                                'bg-surface text-ink shadow-xs' => $status === $key,
                                'text-ink-muted hover:text-ink' => $status !== $key,
                            ])
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        <div wire:loading.delay wire:target="search,status" class="w-full">
            <x-ui.skeleton-rows :rows="4" />
        </div>

        <div wire:loading.remove.delay wire:target="search,status">
            @if ($this->items->isEmpty())
                <div class="p-4 sm:p-6">
                    <x-ui.empty-state
                        icon="tag"
                        :title="$search === '' && $status === 'active' ? __('Add your first catalog item') : __('No catalog items found')"
                        :description="$search === '' && $status === 'active' ? __('Save the products and services you sell to pre-fill future purchases.') : __('Try another search or status filter.')"
                    >
                        @if ($search === '' && $status === 'active' && $this->canCreateItem)
                            <x-ui.button variant="primary" icon="plus" wire:click="startCreating">{{ __('Add catalog item') }}</x-ui.button>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Mobile list (< md) --}}
                <div class="divide-y divide-border-subtle md:hidden">
                    @foreach ($this->items as $item)
                        <x-ui.list-row
                            wire:key="catalog-mobile-{{ $item->id }}"
                            :title="$item->name"
                            :subtitle="$item->default_type === 'recurring' ? __('Recurring (:frequency)', ['frequency' => ucfirst((string) $item->default_frequency)]) : __('One-time')"
                            :href="route('catalog.show', $item)"
                            :amount-minor="$item->default_price_minor"
                            :currency="$this->currency"
                            :status="$item->archived_at === null ? 'received' : 'neutral'"
                            :status-label="$item->archived_at === null ? __('Active') : __('Archived')"
                        />
                    @endforeach
                </div>

                {{-- Desktop table (md+) --}}
                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border-subtle bg-surface-subtle/70 text-xs font-medium text-ink-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3.5 sm:px-5">{{ __('Name') }}</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-3.5">{{ __('Default type') }}</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-3.5">{{ __('Default price') }}</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-3.5">{{ __('Status') }}</th>
                                <th scope="col" class="whitespace-nowrap px-4 py-3.5 text-right sm:px-5"><span class="sr-only">{{ __('Actions') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            @foreach ($this->items as $item)
                                <tr wire:key="catalog-item-{{ $item->id }}" class="text-ink transition-colors duration-150 hover:bg-surface-subtle/60">
                                    <td class="min-w-0 px-4 py-3.5 sm:px-5">
                                        <a href="{{ route('catalog.show', $item) }}" wire:navigate class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                                            {{ $item->name }}
                                        </a>
                                        @if ($item->description)
                                            <p class="mt-0.5 line-clamp-1 max-w-xs text-xs text-ink-muted xl:max-w-sm">{{ $item->description }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-ink-muted">
                                        {{ $item->default_type === 'recurring' ? __('Recurring · :frequency', ['frequency' => ucfirst((string) $item->default_frequency)]) : __('One-time') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 font-medium tabular-nums text-ink"><x-ui.money :amount-minor="$item->default_price_minor" :currency="$this->currency" /></td>
                                    <td class="whitespace-nowrap px-4 py-3.5">
                                        <x-ui.status-pill :status="$item->archived_at === null ? 'received' : 'neutral'" :label="$item->archived_at === null ? __('Active') : __('Archived')" />
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3.5 text-right sm:px-5">
                                        <div class="inline-flex items-center justify-end gap-1.5 whitespace-nowrap">
                                            <x-ui.button size="sm" variant="outline" icon="circle-info" class="whitespace-nowrap" :href="route('catalog.show', $item)" wire:navigate>{{ __('Details') }}</x-ui.button>
                                            <x-ui.button size="sm" variant="outline" icon="pen" class="whitespace-nowrap" wire:click="editItem('{{ $item->id }}')">{{ __('Edit') }}</x-ui.button>
                                            <x-ui.button
                                                size="sm"
                                                variant="ghost"
                                                icon="archive"
                                                class="whitespace-nowrap"
                                                data-confirm="{{ json_encode([
                                                    'title' => $item->archived_at === null ? __('Archive catalog item') : __('Restore catalog item'),
                                                    'message' => $item->archived_at === null ? __('Archive :name? Existing purchases keep their saved snapshot.', ['name' => $item->name]) : __('Restore :name to your active catalog?', ['name' => $item->name]),
                                                    'confirmLabel' => $item->archived_at === null ? __('Archive') : __('Restore'),
                                                    'variant' => $item->archived_at === null ? 'danger' : 'primary',
                                                    'componentId' => $this->getId(),
                                                    'method' => 'toggleArchive',
                                                    'params' => [$item->id],
                                                ], JSON_THROW_ON_ERROR) }}"
                                                x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                            >{{ $item->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($this->items->hasMorePages())
                    <div class="border-t border-border-subtle p-4 md:hidden">
                        <x-ui.button variant="outline" class="w-full" wire:click="loadMore">{{ __('Load more') }}</x-ui.button>
                    </div>
                @endif

                @if ($this->items->hasPages())
                    <div class="hidden border-t border-border-subtle p-4 md:block">{{ $this->items->links() }}</div>
                @endif
            @endif
        </div>
    </x-ui.card>

    <x-ui.modal wire:model="showItemModal" :flush="true" class="md:w-[32rem]">
        <form wire:submit="saveItem" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                <x-ui.heading size="lg">{{ $editingItemId ? __('Edit catalog item') : __('Add catalog item') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Save a reusable product or service for future client purchases.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="name" wire:model="name" :label="__('Name')" :placeholder="__('e.g. Website Care Retainer')" required autofocus />
                <x-ui.money-input name="defaultPrice" wire:model="defaultPrice" :currency="$this->currency" :label="__('Default price')" placeholder="1500" required />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select name="defaultType" wire:model.live="defaultType" :label="__('Default type')">
                        <option value="one_time">{{ __('One-time') }}</option>
                        <option value="recurring">{{ __('Recurring') }}</option>
                    </x-ui.select>

                    @if ($defaultType === 'recurring')
                        <x-ui.select name="defaultFrequency" wire:model="defaultFrequency" :label="__('Default frequency')">
                            <option value="monthly">{{ __('Monthly') }}</option>
                            <option value="yearly">{{ __('Yearly') }}</option>
                        </x-ui.select>
                    @endif
                </div>

                <x-ui.textarea name="description" wire:model="description" :label="__('Description')" :placeholder="__('What is included in this service or item...')" rows="3" />
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                <x-ui.button variant="ghost" type="button" icon="xmark" wire:click="$set('showItemModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button variant="primary" icon="floppy-disk" type="submit">{{ $editingItemId ? __('Save changes') : __('Save item') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
