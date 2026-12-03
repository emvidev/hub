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

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8" x-data="{ actionsOpen: false }">
    <div class="hidden lg:block">
        <a href="{{ route('catalog.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-ink-muted transition-colors duration-150 hover:text-ink">
            <x-ui.icon name="arrow-left" />
            <span>{{ __('Back to catalog') }}</span>
        </a>
    </div>

    <x-ui.card>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-2">
                <div class="flex flex-wrap items-center gap-2.5">
                    <x-ui.heading size="xl" level="1">{{ $catalogItem->name }}</x-ui.heading>
                    <x-ui.status-pill :status="$catalogItem->archived_at === null ? 'received' : 'neutral'" :label="$catalogItem->archived_at === null ? __('Active') : __('Archived')" />
                </div>

                <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                    <span class="text-2xl font-semibold tracking-tight tabular-nums text-ink">
                        <x-ui.money :amount-minor="$catalogItem->default_price_minor" :currency="$this->currency" />
                    </span>
                    <span class="text-sm text-ink-muted">
                        {{ $catalogItem->default_type === 'recurring' ? __('Recurring (:frequency)', ['frequency' => ucfirst((string) $catalogItem->default_frequency)]) : __('One-time') }}
                    </span>
                </div>

                @if ($catalogItem->description)
                    <x-ui.text class="max-w-2xl">{{ $catalogItem->description }}</x-ui.text>
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <x-ui.button
                    variant="primary"
                    icon="plus"
                    x-on:click="$dispatch('open-create-purchase', { catalogItemId: @js($catalogItem->id) })"
                >{{ __('New purchase with this item') }}</x-ui.button>

                <button
                    type="button"
                    x-ref="actionsTrigger"
                    x-on:click="actionsOpen = true"
                    aria-label="{{ __('More actions') }}"
                    class="flex size-11 items-center justify-center rounded-xl border border-border-subtle bg-surface text-ink hover:bg-surface-subtle md:hidden"
                >
                    <x-ui.icon name="ellipsis" />
                </button>

                <div class="hidden items-center gap-2 md:flex">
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
                </div>
            </div>
        </div>
    </x-ui.card>

    {{-- Mobile secondary actions bottom sheet --}}
    <div
        x-cloak
        x-show="actionsOpen"
        x-trap.noscroll.inert="actionsOpen"
        x-on:keydown.escape.window="if (actionsOpen) { actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus()) }"
        class="fixed inset-0 z-50 flex items-end justify-center md:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('Catalog item actions') }}"
    >
        <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close menu') }}" x-on:click="actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus())"></button>
        <div class="relative z-10 w-full rounded-t-sheet border-t border-border-subtle bg-surface px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-sheet">
            <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700" aria-hidden="true"></div>
            <div class="space-y-1">
                <button
                    type="button"
                    wire:click="openEditModal"
                    x-on:click="actionsOpen = false"
                    class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink hover:bg-surface-subtle"
                >
                    <x-ui.icon name="pencil" class="w-4 text-center text-ink-muted" />
                    <span>{{ __('Edit') }}</span>
                </button>
                <button
                    type="button"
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
                    x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                    class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink hover:bg-surface-subtle"
                >
                    <x-ui.icon name="archive" class="w-4 text-center text-ink-muted" />
                    <span>{{ $catalogItem->archived_at === null ? __('Archive') : __('Restore') }}</span>
                </button>
            </div>
        </div>
    </div>

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
            <x-ui.upgrade-contact :workspace="$this->workspace()" class="ml-1" />
        </x-ui.callout>
    @enderror

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4">
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted sm:text-sm">{{ __('Active purchases') }}</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-ink">{{ $this->stats['active_count'] }}</p>
        </x-ui.card>
        <x-ui.card>
            <p class="text-xs font-medium text-ink-muted sm:text-sm">{{ __('Recurring purchases') }}</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums text-ink">{{ $this->stats['recurring_count'] }}</p>
        </x-ui.card>
        <x-ui.kpi
            :label="__('Total received')"
            :amount-minor="$this->stats['total_received_minor']"
            :currency="$this->currency"
            class="col-span-2 sm:col-span-1"
        />
    </section>

    <x-ui.card :flush="true">
        <div class="border-b border-border-subtle px-4 py-3.5 sm:px-5">
            <x-ui.heading size="lg">{{ __('Purchases using this item') }}</x-ui.heading>
        </div>

        @if ($this->purchases->isEmpty())
            <div class="p-4 sm:p-5">
                <x-ui.empty-state
                    icon="file-lines"
                    :title="__('No purchases yet')"
                    :description="__('No purchases have used this catalog item yet.')"
                />
            </div>
        @else
            <div class="divide-y divide-border-subtle">
                @foreach ($this->purchases as $purchase)
                    @php
                        $purchaseStatus = match ($purchase->status) {
                            'active' => 'received',
                            'paused' => 'due_today',
                            'cancelled' => 'overdue',
                            default => 'neutral',
                        };
                    @endphp
                    <x-ui.list-row
                        wire:key="catalog-purchase-{{ $purchase->id }}"
                        :title="$purchase->title"
                        :subtitle="$purchase->client->displayName()"
                        :href="route('purchases.show', $purchase)"
                        :amount-minor="$purchase->amount_minor"
                        :currency="$purchase->currency"
                        :status="$purchaseStatus"
                        :status-label="ucfirst($purchase->status)"
                    />
                @endforeach
            </div>
        @endif
    </x-ui.card>

    <x-ui.modal wire:model="showEditModal" :flush="true" class="max-w-lg">
        <form wire:submit="saveItem" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                <x-ui.heading size="lg">{{ __('Edit catalog item') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Existing purchases keep their saved snapshot.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="name" wire:model="name" :label="__('Name')" :placeholder="__('e.g. Website Care Retainer')" required />
                <x-ui.textarea name="description" wire:model="description" :label="__('Description (optional)')" :placeholder="__('What is included in this service or item...')" rows="2" />
                <x-ui.input name="defaultPrice" wire:model="defaultPrice" :label="__('Default price (:currency)', ['currency' => $this->currency])" type="number" inputmode="decimal" placeholder="1500" min="0" max="9999999999" :step="\App\Support\Currency::step($this->currency)" required />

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

            <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                <x-ui.button type="button" variant="ghost" wire:click="$set('showEditModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save changes') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <livewire:pages::purchases.create-form :locked-catalog-item-id="$catalogItem->id" />
</div>
