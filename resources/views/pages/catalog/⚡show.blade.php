<?php

use App\Actions\ToggleArchive;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Catalog item')] class extends Component
{
    public CatalogItem $catalogItem;

    public bool $showEditModal = false;

    public string $name = '';

    public string $description = '';

    public string $defaultPrice = '0.00';

    public string $defaultType = 'one_time';

    public string $defaultFrequency = 'monthly';

    public function mount(CatalogItem $catalogItem): void
    {
        Gate::authorize('view', $catalogItem);
        $this->catalogItem = $catalogItem;
        $this->fillForm();
    }

    #[Computed]
    public function currency(): string
    {
        return $this->workspace()->currency;
    }

    /**
     * @return Collection<int, Purchase>
     */
    #[Computed]
    public function purchases(): Collection
    {
        return Purchase::query()
            ->with('client')
            ->where('catalog_item_id', $this->catalogItem->id)
            ->latest('id')
            ->get();
    }

    /**
     * @return array{active_count: int, recurring_count: int, total_received_minor: int}
     */
    #[Computed]
    public function stats(): array
    {
        $purchases = $this->purchases;

        $totalReceived = (int) Charge::query()
            ->paid()
            ->notVoid()
            ->whereHas('purchase', fn ($q) => $q->where('catalog_item_id', $this->catalogItem->id))
            ->sum('amount_minor');

        return [
            'active_count' => $purchases->where('status', 'active')->count(),
            'recurring_count' => $purchases->where('type', 'recurring')->count(),
            'total_received_minor' => $totalReceived,
        ];
    }

    public function openEditModal(): void
    {
        Gate::authorize('update', $this->catalogItem);
        $this->resetValidation();
        $this->fillForm();
        $this->showEditModal = true;
    }

    public function saveItem(): void
    {
        Gate::authorize('update', $this->catalogItem);
        $workspace = $this->workspace();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'defaultPrice' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,'.Currency::fractionDigits($workspace->currency)],
            'defaultType' => ['required', Rule::in(['one_time', 'recurring'])],
            'defaultFrequency' => ['nullable', 'required_if:defaultType,recurring', Rule::in(['monthly', 'yearly'])],
        ]);

        $this->catalogItem->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?: null,
            'default_price_minor' => Currency::toMinor((string) $validated['defaultPrice'], $workspace->currency),
            'default_type' => $validated['defaultType'],
            'default_frequency' => $validated['defaultType'] === 'recurring' ? $validated['defaultFrequency'] : null,
        ]);

        $this->catalogItem->refresh();
        $this->showEditModal = false;
        unset($this->purchases, $this->stats);

        $this->dispatch('notify', message: __('Catalog item updated.'));
    }

    public function toggleArchive(ToggleArchive $toggleArchive): void
    {
        Gate::authorize('update', $this->catalogItem);

        $result = $toggleArchive->handle($this->catalogItem, $this->workspace());
        $this->catalogItem->refresh();

        $this->dispatch('notify', message: $result === 'restored' ? __('Catalog item restored.') : __('Catalog item archived.'));
    }

    private function fillForm(): void
    {
        $this->name = $this->catalogItem->name;
        $this->description = $this->catalogItem->description ?? '';
        $this->defaultPrice = Currency::fromMinor($this->catalogItem->default_price_minor, $this->currency);
        $this->defaultType = $this->catalogItem->default_type;
        $this->defaultFrequency = $this->catalogItem->default_frequency ?? 'monthly';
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
            <a href="{{ route('catalog.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-zinc-600 transition-colors duration-150 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white">
                <x-ui.icon name="arrow-left" />
                <span>{{ __('Back to catalog') }}</span>
            </a>

            <div class="flex flex-wrap items-center gap-3">
                <x-ui.heading size="xl" level="1">{{ $catalogItem->name }}</x-ui.heading>
                <x-ui.badge :color="$catalogItem->archived_at === null ? 'green' : 'zinc'">
                    {{ $catalogItem->archived_at === null ? __('Active') : __('Archived') }}
                </x-ui.badge>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                <span>
                    {{ $catalogItem->default_type === 'recurring' ? __('Recurring (:frequency)', ['frequency' => ucfirst((string) $catalogItem->default_frequency)]) : __('One-time') }}
                </span>
                <span class="font-mono font-medium text-zinc-950 dark:text-white">
                    {{ Currency::format($catalogItem->default_price_minor, $this->currency) }}
                </span>
            </div>

            @if ($catalogItem->description)
                <x-ui.text class="max-w-2xl">{{ $catalogItem->description }}</x-ui.text>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outline" icon="pencil" wire:click="openEditModal">{{ __('Edit') }}</x-ui.button>
            <x-ui.button
                variant="outline"
                icon="archive"
                :data-confirm="\Illuminate\Support\Js::from([
                    'title' => $catalogItem->archived_at === null ? __('Archive catalog item') : __('Restore catalog item'),
                    'message' => $catalogItem->archived_at === null
                        ? __('Archive :name? Existing purchases keep their saved snapshot.', ['name' => $catalogItem->name])
                        : __('Restore :name to your active catalog?', ['name' => $catalogItem->name]),
                    'confirmLabel' => $catalogItem->archived_at === null ? __('Archive') : __('Restore'),
                    'variant' => $catalogItem->archived_at === null ? 'danger' : 'primary',
                    'componentId' => $this->getId(),
                    'method' => 'toggleArchive',
                ])"
                x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
            >{{ $catalogItem->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>

            <x-ui.button
                variant="primary"
                icon="plus"
                x-on:click="$dispatch('open-create-purchase', { catalogItemId: @js($catalogItem->id) })"
            >{{ __('New purchase with this item') }}</x-ui.button>
        </div>
    </div>

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    <section class="grid divide-y divide-zinc-200 overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
        <div class="p-5">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Active purchases') }}</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">{{ $this->stats['active_count'] }}</p>
        </div>
        <div class="p-5">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Recurring purchases') }}</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">{{ $this->stats['recurring_count'] }}</p>
        </div>
        <div class="p-5">
            <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">{{ __('Total received') }}</p>
            <p class="mt-2 text-2xl font-semibold text-zinc-950 dark:text-white">
                <x-ui.money :amount-minor="$this->stats['total_received_minor']" :currency="$this->currency" />
            </p>
        </div>
    </section>

    <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-900">
        <x-ui.heading size="lg">{{ __('Purchases using this item') }}</x-ui.heading>

        @if ($this->purchases->isEmpty())
            <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No purchases have used this catalog item yet.') }}</p>
        @else
            <div class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ($this->purchases as $purchase)
                    <div wire:key="catalog-purchase-{{ $purchase->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                        <div class="min-w-0">
                            <a href="{{ route('purchases.show', $purchase) }}" wire:navigate class="font-medium text-zinc-950 hover:underline dark:text-white">
                                {{ $purchase->title }}
                            </a>
                            <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $purchase->client->displayName() }} · <span class="font-mono">{{ Currency::format($purchase->amount_minor, $purchase->currency) }}</span>
                            </div>
                        </div>
                        <x-ui.badge :color="$purchase->status === 'active' ? 'green' : ($purchase->status === 'paused' ? 'amber' : 'zinc')">
                            {{ ucfirst($purchase->status) }}
                        </x-ui.badge>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <x-ui.modal wire:model="showEditModal" :flush="true" class="max-w-lg">
        <form wire:submit="saveItem" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ __('Edit catalog item') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Existing purchases keep their saved snapshot.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="name" wire:model="name" :label="__('Name')" required />
                <x-ui.textarea name="description" wire:model="description" :label="__('Description (optional)')" rows="2" />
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
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.button type="button" variant="ghost" wire:click="$set('showEditModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save changes') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <livewire:pages::purchases.create-form :locked-catalog-item-id="$catalogItem->id" />
</div>
