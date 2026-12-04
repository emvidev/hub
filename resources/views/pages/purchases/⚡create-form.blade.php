<?php

use App\Actions\CreatePurchase;
use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\InvoiceNumberSuggester;
use App\Services\PlanEntitlements;
use App\Support\Currency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?string $lockedClientId = null;

    #[Locked]
    public ?string $lockedCatalogItemId = null;

    #[Locked]
    public string $initialClientId = '';

    #[Locked]
    public bool $listenToShell = false;

    public bool $showCreateModal = false;

    public bool $creatingInlineClient = false;

    public string $inlineClientName = '';

    public string $inlineClientContactName = '';

    public string $inlineClientEmail = '';

    public string $clientId = '';

    public string $catalogItemId = '';

    public string $title = '';

    public string $amount = '0.00';

    public string $type = 'recurring';

    public string $paymentTerms = Purchase::TERMS_FULL;

    public string $depositAmount = '';

    public string $depositDueDate = '';

    public string $workStatus = Purchase::WORK_NOT_STARTED;

    public string $deadline = '';

    public string $invoiceNumber = '';

    public string $frequency = 'monthly';

    public string $anchorDate = '';

    public string $endDate = '';

    public string $description = '';

    public string $internalNotes = '';

    public bool $clientRemindersEnabled = true;

    public bool $autoInvoice = true;

    public bool $showMoreOptions = false;

    public function mount(): void
    {
        $this->resetForm();
    }

    #[On('open-shell-create-purchase')]
    public function openFromShell(): void
    {
        if (! $this->listenToShell) {
            return;
        }

        $this->openCreateModal();
    }

    #[On('open-create-purchase')]
    public function startCreating(?string $clientId = null, ?string $catalogItemId = null): void
    {
        if ($this->listenToShell) {
            return;
        }

        $this->openCreateModal($clientId, $catalogItemId);
    }

    private function openCreateModal(?string $clientId = null, ?string $catalogItemId = null): void
    {
        $this->resetForm();

        if ($this->lockedClientId !== null) {
            $this->clientId = $this->lockedClientId;
            $this->creatingInlineClient = false;
        } elseif ($clientId !== null && $clientId !== '') {
            $this->clientId = $clientId;
        }

        if ($this->lockedCatalogItemId !== null) {
            $this->catalogItemId = $this->lockedCatalogItemId;
            $this->updatedCatalogItemId();
        } elseif ($catalogItemId !== null && $catalogItemId !== '') {
            $this->catalogItemId = $catalogItemId;
            $this->updatedCatalogItemId();
        }

        $this->showCreateModal = true;
    }

    #[Computed]
    public function currency(): string
    {
        return $this->workspace()->currency;
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()
            ->whereNull('archived_at')
            ->get()
            ->sortBy(fn (Client $client): string => mb_strtolower($client->displayName()), SORT_NATURAL)
            ->values();
    }

    #[Computed]
    public function lockedClient(): ?Client
    {
        if ($this->lockedClientId === null) {
            return null;
        }

        return Client::query()->find($this->lockedClientId);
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
    public function hubInvoicesEnabled(): bool
    {
        return InvoiceSettings::forWorkspace($this->workspace())->enabled;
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

        $client = Client::query()->find($this->clientId);

        return $client !== null && (string) $client->email !== '' && $client->reminders_enabled;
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

    #[Computed]
    public function suggestedInvoiceNumber(): ?string
    {
        return app(InvoiceNumberSuggester::class)->suggestForWorkspace($this->workspace());
    }

    public function useSuggestedInvoiceNumber(): void
    {
        $suggestion = $this->suggestedInvoiceNumber;
        if ($suggestion !== null) {
            $this->invoiceNumber = $suggestion;
        }
    }

    public function setDepositPercentage(int $percent): void
    {
        if (! is_numeric($this->amount) || (float) $this->amount <= 0) {
            return;
        }

        $currency = $this->currency;
        $totalMinor = Currency::toMinor((string) $this->amount, $currency);
        $depositMinor = (int) round(($totalMinor * $percent) / 100);
        $digits = Currency::fractionDigits($currency);
        $divisor = 10 ** $digits;

        $this->depositAmount = $digits === 0
            ? (string) $depositMinor
            : number_format($depositMinor / $divisor, $digits, '.', '');
    }

    #[Computed]
    public function balanceFormatted(): ?string
    {
        if (! is_numeric($this->amount) || ! is_numeric($this->depositAmount)) {
            return null;
        }

        $currency = $this->currency;
        $totalMinor = Currency::toMinor((string) $this->amount, $currency);
        $depositMinor = Currency::toMinor((string) $this->depositAmount, $currency);
        $balanceMinor = $totalMinor - $depositMinor;

        if ($balanceMinor <= 0) {
            return null;
        }

        return Currency::format($balanceMinor, $currency);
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

        $effectiveClientId = $this->lockedClientId ?? $this->clientId;
        $inline = $this->lockedClientId === null && $this->creatingInlineClient;

        $validated = $this->validate([
            'clientId' => $inline || $this->lockedClientId !== null
                ? ['nullable']
                : ['required', 'string', Rule::exists('clients', 'id')->where('workspace_id', $workspace->id)],
            'inlineClientName' => $inline ? ['required', 'string', 'max:255'] : ['nullable'],
            'inlineClientContactName' => ['nullable', 'string', 'max:255'],
            'inlineClientEmail' => $inline ? ['nullable', 'email', 'max:255'] : ['nullable'],
            'catalogItemId' => ['nullable', 'string', Rule::exists('catalog_items', 'id')->where('workspace_id', $workspace->id)],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999', 'decimal:0,'.Currency::fractionDigits($workspace->currency)],
            'type' => ['required', Rule::in(['one_time', 'recurring'])],
            'paymentTerms' => ['nullable', 'required_if:type,one_time', Rule::in([Purchase::TERMS_FULL, Purchase::TERMS_DEPOSIT])],
            'depositAmount' => $this->type === 'one_time' && $this->paymentTerms === Purchase::TERMS_DEPOSIT
                ? ['required', 'numeric', 'gt:0', 'decimal:0,'.Currency::fractionDigits($workspace->currency)]
                : ['nullable'],
            'depositDueDate' => ['nullable', 'date'],
            'workStatus' => ['nullable', 'required_if:type,one_time', Rule::in([Purchase::WORK_NOT_STARTED, Purchase::WORK_IN_PROGRESS, Purchase::WORK_DELIVERED])],
            'invoiceNumber' => ['nullable', 'string', 'max:50'],
            'deadline' => ['nullable', 'date'],
            'frequency' => ['nullable', 'required_if:type,recurring', Rule::in(['monthly', 'yearly'])],
            'anchorDate' => ['nullable', 'required_if:type,recurring', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:anchorDate'],
            'description' => ['nullable', 'string', 'max:5000'],
            'internalNotes' => ['nullable', 'string', 'max:5000'],
            'clientRemindersEnabled' => ['boolean'],
            'autoInvoice' => ['boolean'],
        ]);

        if ($this->lockedClientId !== null) {
            Client::query()->where('workspace_id', $workspace->id)->findOrFail($this->lockedClientId);
        }

        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $totalMinor = Currency::toMinor((string) $validated['amount'], $workspace->currency);
        $depositMinor = ($validated['type'] === 'one_time' && $validated['paymentTerms'] === Purchase::TERMS_DEPOSIT)
            ? Currency::toMinor((string) $validated['depositAmount'], $workspace->currency)
            : null;

        if ($depositMinor !== null && ($depositMinor <= 0 || $depositMinor >= $totalMinor)) {
            $this->addError('depositAmount', __('Deposit must be greater than 0 and less than the total amount.'));

            return;
        }

        $purchase = $action->handle($workspace, $actor, [
            'client_id' => $inline ? null : $effectiveClientId,
            'inline_client' => $inline ? [
                'name' => (string) $validated['inlineClientName'],
                'contact_name' => $validated['inlineClientContactName'] ?: null,
                'email' => $validated['inlineClientEmail'] ?: null,
            ] : null,
            'catalog_item_id' => $validated['catalogItemId'] ?: null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?: null,
            'type' => $validated['type'],
            'payment_terms' => $validated['type'] === 'one_time' ? $validated['paymentTerms'] : null,
            'deposit_amount_minor' => $depositMinor,
            'deposit_due_date' => $validated['type'] === 'one_time' && $validated['paymentTerms'] === Purchase::TERMS_DEPOSIT ? ($validated['depositDueDate'] ?: null) : null,
            'amount_minor' => $totalMinor,
            'work_status' => $validated['type'] === 'one_time' ? $validated['workStatus'] : null,
            'invoice_number' => $validated['type'] === 'one_time' ? (trim((string) ($validated['invoiceNumber'] ?? '')) ?: null) : null,
            'deadline' => $validated['type'] === 'one_time' ? ($validated['deadline'] ?: null) : null,
            'frequency' => $validated['type'] === 'recurring' ? $validated['frequency'] : null,
            'anchor_date' => $validated['type'] === 'recurring' ? $validated['anchorDate'] : null,
            'end_date' => $validated['type'] === 'recurring' ? ($validated['endDate'] ?: null) : null,
            'client_reminders_enabled' => $validated['clientRemindersEnabled'],
            'auto_invoice' => $validated['autoInvoice'] ?? true,
            'internal_notes' => $validated['internalNotes'] ?: null,
        ]);

        $this->showCreateModal = false;
        session()->flash('notify', __('Purchase recorded.'));
        $this->redirectRoute('purchases.show', $purchase, navigate: true);
    }

    private function resetForm(): void
    {
        $today = $this->workspace()->today();
        $this->reset([
            'creatingInlineClient',
            'inlineClientName',
            'inlineClientEmail',
            'catalogItemId',
            'title',
            'description',
            'internalNotes',
            'deadline',
            'invoiceNumber',
            'endDate',
            'showMoreOptions',
        ]);
        $this->clientId = $this->lockedClientId ?? $this->initialClientId;
        $this->amount = '';
        $this->type = 'recurring';
        $this->paymentTerms = Purchase::TERMS_FULL;
        $this->depositAmount = '';
        $this->depositDueDate = $today->toDateString();
        $this->workStatus = Purchase::WORK_NOT_STARTED;
        $this->frequency = 'monthly';
        $this->anchorDate = $today->toDateString();
        $this->clientRemindersEnabled = true;

        if ($this->lockedCatalogItemId !== null) {
            $this->catalogItemId = $this->lockedCatalogItemId;
            $this->updatedCatalogItemId();
        }

        $this->resetValidation();
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<x-ui.bottom-sheet wire:model="showCreateModal" :flush="true" class="max-w-2xl">
    <form wire:submit="savePurchase" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <x-ui.heading size="lg">{{ __('Add purchase') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ __('Record an agreement once. Hub tracks its expected payments and due dates.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
            <div class="space-y-3">
                @if ($this->lockedClient !== null)
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50/70 px-4 py-3 dark:border-zinc-800 dark:bg-zinc-800/40">
                        <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client') }}</div>
                        <div class="mt-0.5 text-sm font-medium text-zinc-950 dark:text-white">
                            {{ $this->lockedClient->secondaryLabel() ? $this->lockedClient->displayName().' — '.$this->lockedClient->secondaryLabel() : $this->lockedClient->displayName() }}
                        </div>
                    </div>
                @else
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Client') }}</span>
                        <button type="button" wire:click="$toggle('creatingInlineClient')" class="text-xs font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">
                            {{ $creatingInlineClient ? __('Choose existing client') : __('+ New client') }}
                        </button>
                    </div>

                    @if ($creatingInlineClient)
                        <div class="grid gap-3 rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 sm:grid-cols-2 dark:border-zinc-800 dark:bg-zinc-800/40">
                            <x-ui.input name="inlineClientName" wire:model="inlineClientName" :label="__('Business name')" :placeholder="__('e.g. Kestrel Coffee')" required />
                            <x-ui.input name="inlineClientContactName" wire:model="inlineClientContactName" :label="__('Person in charge (optional)')" :placeholder="__('e.g. Avery Chen')" />
                            <x-ui.input name="inlineClientEmail" wire:model="inlineClientEmail" type="email" :label="__('Email (optional)')" placeholder="avery@kestrel.test" class="sm:col-span-2" />
                        </div>
                    @else
                        <x-ui.select name="clientId" wire:model.live="clientId" :searchable="$this->clients->count() > 10" required>
                            <option value="">{{ __('Choose a client') }}</option>
                            @foreach ($this->clients as $clientOption)
                                <option value="{{ $clientOption->id }}">
                                    {{ $clientOption->secondaryLabel() ? $clientOption->displayName().' — '.$clientOption->secondaryLabel() : $clientOption->displayName() }}
                                </option>
                            @endforeach
                        </x-ui.select>
                    @endif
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
                <x-ui.money-input name="amount" wire:model="amount" :currency="$this->currency" :label="__('Amount')" placeholder="1500" required />
            </div>

            <div class="grid gap-2">
                <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Type') }}</span>
                <div class="inline-flex w-fit rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="radiogroup">
                    @foreach (['recurring' => __('Recurring'), 'one_time' => __('One-time')] as $typeKey => $typeLabel)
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
                <div class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50/70 p-4 dark:border-zinc-800 dark:bg-zinc-800/40">
                    <div class="grid gap-2">
                        <span class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('How is it paid?') }}</span>
                        <div class="inline-flex w-fit rounded-lg bg-zinc-200/70 p-1 dark:bg-zinc-900" role="radiogroup">
                            @foreach ([\App\Models\Purchase::TERMS_FULL => __('Full payment'), \App\Models\Purchase::TERMS_DEPOSIT => __('Deposit + balance')] as $termsKey => $termsLabel)
                                <button
                                    type="button"
                                    wire:click="$set('paymentTerms', '{{ $termsKey }}')"
                                    @class([
                                        'rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150',
                                        'bg-white text-zinc-950 shadow-xs dark:bg-zinc-800 dark:text-white' => $paymentTerms === $termsKey,
                                        'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $paymentTerms !== $termsKey,
                                    ])
                                >{{ $termsLabel }}</button>
                            @endforeach
                        </div>
                    </div>

                    @if ($paymentTerms === \App\Models\Purchase::TERMS_FULL)
                        <p class="text-xs text-ink-muted">{{ __('One full payment, due when the work is marked Delivered.') }}</p>
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-2">
                                <x-ui.money-input
                                    name="depositAmount"
                                    wire:model.live="depositAmount"
                                    :currency="$this->currency"
                                    :label="__('Deposit amount')"
                                    placeholder="500"
                                    required
                                />
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="setDepositPercentage(30)" class="inline-flex min-h-7 items-center rounded-full border border-border-subtle bg-surface px-2.5 text-xs font-medium text-ink hover:bg-surface-subtle">30%</button>
                                    <button type="button" wire:click="setDepositPercentage(50)" class="inline-flex min-h-7 items-center rounded-full border border-border-subtle bg-surface px-2.5 text-xs font-medium text-ink hover:bg-surface-subtle">50%</button>
                                </div>
                            </div>
                            <x-ui.date-picker name="depositDueDate" wire:model="depositDueDate" :label="__('Deposit due date')" required />
                        </div>

                        @if ($this->balanceFormatted !== null)
                            <p class="text-xs text-ink-muted">
                                {{ __('Balance (due on delivery):') }} <strong class="font-medium tabular-nums text-ink">{{ $this->balanceFormatted }}</strong>
                            </p>
                        @endif
                    @endif
                </div>

                <x-ui.select name="workStatus" wire:model="workStatus" :label="__('Work status')">
                    <option value="not_started">{{ __('Not started') }}</option>
                    <option value="in_progress">{{ __('In progress') }}</option>
                    <option value="delivered">{{ __('Delivered') }}</option>
                </x-ui.select>

                <div class="space-y-2">
                    <x-ui.input
                        name="invoiceNumber"
                        wire:model.live.debounce.200ms="invoiceNumber"
                        :label="__('Invoice number (optional)')"
                        :placeholder="$this->suggestedInvoiceNumber ?? '2026-041'"
                        maxlength="50"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                    />
                    @if (trim($invoiceNumber) === '' && $this->suggestedInvoiceNumber !== null)
                        <button
                            type="button"
                            wire:click="useSuggestedInvoiceNumber"
                            class="inline-flex min-h-8 items-center rounded-full border border-border-subtle bg-surface-subtle px-3 text-xs font-medium text-ink hover:bg-zinc-200 dark:hover:bg-zinc-700"
                        >
                            {{ __('Use :next', ['next' => $this->suggestedInvoiceNumber]) }}
                        </button>
                    @endif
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
                        <x-ui.textarea name="description" wire:model="description" :label="__('Description')" :placeholder="__('Scope, deliverables, or billing period...')" rows="2" />
                        <x-ui.textarea name="internalNotes" wire:model="internalNotes" :label="__('Internal notes')" :placeholder="__('Private notes for your team...')" rows="2" />
                        @if ($this->showClientReminderToggle)
                            <x-ui.switch wire:model="clientRemindersEnabled" :label="__('Send this client email reminders')" :description="__('Clients only receive reminders when workspace client reminders are turned on.')" />
                        @endif
                        @if ($this->hubInvoicesEnabled)
                            <x-ui.switch wire:model="autoInvoice" :label="__('Let Hub invoice this purchase')" :description="__('Turn off if you send an official or taxed invoice for this client.')" />
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/70 px-6 py-4">
            <x-ui.button type="button" variant="ghost" icon="xmark" wire:click="$set('showCreateModal', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save purchase') }}</x-ui.button>
        </div>
    </form>
</x-ui.bottom-sheet>
