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

    public bool $showItemModal = false;

    public ?string $editingItemId = null;

    public string $name = '';

    public string $description = '';

    public string $defaultPrice = '0.00';

    public string $defaultType = 'one_time';

    public string $defaultFrequency = 'monthly';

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
            ->paginate(10);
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
        $this->defaultPrice = Currency::fromMinor(0, $this->currency);
        $this->defaultType = 'one_time';
        $this->defaultFrequency = 'monthly';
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
            <x-ui.heading size="xl" level="1">{{ __('Catalog') }}</x-ui.heading>
            <x-ui.text>{{ __('Save reusable products and services with default pricing and billing type.') }}</x-ui.text>
        </div>

        <x-ui.button variant="primary" icon="plus" wire:click="startCreating" :disabled="! $this->canCreateItem">{{ __('Add catalog item') }}</x-ui.button>
    </header>

    @if (! $this->canCreateItem && $this->itemLimit !== null)
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ __('You have reached the limit of :limit active catalog items. Archive unused items to add new ones.', ['limit' => $this->itemLimit]) }}
        </x-ui.callout>
    @endif

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-baseline gap-2.5">
                <x-ui.heading size="lg">{{ __('Products and services') }}</x-ui.heading>
                <span class="text-sm tabular-nums text-zinc-500 dark:text-zinc-400">{{ trans_choice(':count item|:count items', $this->items->total(), ['count' => $this->items->total()]) }}</span>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-ui.input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search catalog')" class="w-full sm:w-64" />
                <div class="inline-flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Filter catalog status') }}">
                    @foreach (['active' => __('Active'), 'archived' => __('Archived')] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('status', '{{ $key }}')"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150',
                                'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $status === $key,
                                'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $status !== $key,
                            ])
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($this->items->isEmpty())
            <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <div class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    <x-ui.icon name="tag" class="text-zinc-400" />
                </div>
                <x-ui.heading size="lg">{{ $search === '' && $status === 'active' ? __('Add your first catalog item') : __('No catalog items found') }}</x-ui.heading>
                <x-ui.text class="max-w-md">{{ $search === '' && $status === 'active' ? __('Save the products and services you sell to pre-fill future purchases.') : __('Try another search or status filter.') }}</x-ui.text>
                @if ($search === '' && $status === 'active' && $this->canCreateItem)
                    <x-ui.button variant="primary" icon="plus" class="mt-2" wire:click="startCreating">{{ __('Add catalog item') }}</x-ui.button>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="px-6 py-3.5">{{ __('Name') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Default type') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Default price') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Status') }}</th>
                            <th scope="col" class="px-6 py-3.5 text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->items as $item)
                            <tr wire:key="catalog-item-{{ $item->id }}" class="text-zinc-700 transition-colors duration-150 hover:bg-zinc-50/70 dark:text-zinc-200 dark:hover:bg-zinc-800/40">
                                <td class="px-6 py-4">
                                    <a href="{{ route('catalog.show', $item) }}" wire:navigate class="font-medium text-zinc-950 transition-colors duration-150 hover:text-indigo-600 dark:text-white dark:hover:text-indigo-400">
                                        {{ $item->name }}
                                    </a>
                                    @if ($item->description)
                                        <div class="mt-0.5 max-w-md truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $item->description }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    {{ $item->default_type === 'recurring' ? __('Recurring (:frequency)', ['frequency' => ucfirst((string) $item->default_frequency)]) : __('One-time') }}
                                </td>
                                <td class="px-6 py-4 font-medium text-zinc-950 dark:text-white"><x-ui.money :amount-minor="$item->default_price_minor" :currency="$this->currency" /></td>
                                <td class="px-6 py-4">
                                    <x-ui.badge :color="$item->archived_at === null ? 'green' : 'zinc'">{{ $item->archived_at === null ? __('Active') : __('Archived') }}</x-ui.badge>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="inline-flex items-center justify-end gap-2 whitespace-nowrap">
                                        <x-ui.button size="sm" variant="outline" icon="pen" wire:click="editItem('{{ $item->id }}')">{{ __('Edit') }}</x-ui.button>
                                        <x-ui.button
                                            size="sm"
                                            variant="outline"
                                            icon="archive"
                                            x-on:click="$dispatch('confirm-action', {
                                                title: @js($item->archived_at === null ? __('Archive catalog item') : __('Restore catalog item')),
                                                message: @js($item->archived_at === null ? __('Archive :name? Existing purchases keep their saved snapshot.', ['name' => $item->name]) : __('Restore :name to your active catalog?', ['name' => $item->name])),
                                                confirmLabel: @js($item->archived_at === null ? __('Archive') : __('Restore')),
                                                variant: @js($item->archived_at === null ? 'danger' : 'primary'),
                                                componentId: $wire.__instance.id,
                                                method: 'toggleArchive',
                                                params: [@js($item->id)]
                                            })"
                                        >{{ $item->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->items->hasPages())
                <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">{{ $this->items->links() }}</div>
            @endif
        @endif
    </section>

    <x-ui.modal wire:model="showItemModal" :flush="true" class="md:w-[32rem]">
        <form wire:submit="saveItem" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ $editingItemId ? __('Edit catalog item') : __('Add catalog item') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Save a reusable product or service for future client purchases.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="name" wire:model="name" :label="__('Name')" required autofocus />
                <x-ui.input name="defaultPrice" wire:model="defaultPrice" :label="__('Default price (:currency)', ['currency' => $this->currency])" type="number" min="0" max="9999999999" :step="\App\Support\Currency::step($this->currency)" required />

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

                <x-ui.textarea name="description" wire:model="description" :label="__('Description')" rows="3" />
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.button variant="ghost" type="button" icon="xmark" wire:click="$set('showItemModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button variant="primary" icon="floppy-disk" type="submit">{{ $editingItemId ? __('Save changes') : __('Save item') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
