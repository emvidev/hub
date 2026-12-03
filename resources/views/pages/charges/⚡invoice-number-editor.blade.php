<?php

use App\Actions\SetChargeInvoiceNumber;
use App\Models\Charge;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\InvoiceNumberSuggester;
use App\Support\Currency;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public ?string $initialChargeId = null;

    public bool $open = false;

    public ?string $chargeId = null;

    public string $invoiceNumber = '';

    public bool $hadInitialNumber = false;

    public string $paymentSummary = '';

    public function mount(): void
    {
        if ($this->initialChargeId !== null && $this->initialChargeId !== '') {
            $charge = Charge::query()->with(['purchase.client'])->find($this->initialChargeId);
            if ($charge !== null && $charge->voided_at === null && Gate::allows('update', $charge->purchase)) {
                $this->populateForCharge($charge);
                $this->open = true;
            }
        }
    }

    #[On('open-invoice-editor')]
    public function openEditor(string $chargeId): void
    {
        $charge = Charge::query()->with(['purchase.client'])->findOrFail($chargeId);
        Gate::authorize('update', $charge->purchase);

        if ($charge->voided_at !== null) {
            throw ValidationException::withMessages([
                'invoiceNumber' => __('Voided payments cannot have an invoice number.'),
            ]);
        }

        $this->populateForCharge($charge);
        $this->open = true;
    }

    public function useSuggestion(): void
    {
        $suggestion = $this->suggestedNumber;
        if ($suggestion !== null) {
            $this->invoiceNumber = $suggestion;
        }
    }

    public function save(SetChargeInvoiceNumber $action): void
    {
        if ($this->chargeId === null) {
            return;
        }

        $charge = Charge::query()->with('purchase')->findOrFail($this->chargeId);
        Gate::authorize('update', $charge->purchase);

        $validated = $this->validate([
            'invoiceNumber' => ['nullable', 'string', 'max:50'],
        ]);

        $actor = Auth::user();
        $previous = $action->handle(
            charge: $charge,
            invoiceNumber: $validated['invoiceNumber'] ?? null,
            actor: $actor instanceof User ? $actor : null,
        );

        $this->open = false;
        $this->reset(['chargeId', 'invoiceNumber', 'hadInitialNumber', 'paymentSummary']);
        unset($this->suggestedNumber, $this->duplicateMatch);

        $this->dispatch('invoice-number-updated');
        $this->dispatch(
            'notify',
            message: __('Invoice no. saved'),
            undoLabel: __('Undo'),
            undoComponentId: $this->getId(),
            undoMethod: 'restoreInvoiceNumber',
            undoParams: [$charge->id, $previous],
        );
    }

    public function removeNumber(SetChargeInvoiceNumber $action): void
    {
        $this->invoiceNumber = '';
        $this->save($action);
    }

    public function restoreInvoiceNumber(string $chargeId, ?string $previousNumber, SetChargeInvoiceNumber $action): void
    {
        $charge = Charge::query()->with('purchase')->findOrFail($chargeId);
        Gate::authorize('update', $charge->purchase);

        $actor = Auth::user();
        $action->handle(
            charge: $charge,
            invoiceNumber: $previousNumber !== '' ? $previousNumber : null,
            actor: $actor instanceof User ? $actor : null,
        );

        unset($this->suggestedNumber, $this->duplicateMatch);
        $this->dispatch('invoice-number-updated');
        $this->dispatch('notify', message: __('Invoice number restored.'));
    }

    #[Computed]
    public function suggestedNumber(): ?string
    {
        $workspace = $this->workspace();

        return $workspace !== null
            ? app(InvoiceNumberSuggester::class)->suggestForWorkspace($workspace)
            : null;
    }

    /**
     * @return array{title: string, dueDate: string}|null
     */
    #[Computed]
    public function duplicateMatch(): ?array
    {
        $trimmed = trim($this->invoiceNumber);
        if ($trimmed === '' || $this->chargeId === null) {
            return null;
        }

        $match = Charge::query()
            ->with('purchase')
            ->whereNull('voided_at')
            ->where('id', '!=', $this->chargeId)
            ->where('invoice_number', $trimmed)
            ->first();

        if ($match === null) {
            return null;
        }

        return [
            'title' => $match->purchase->title,
            'dueDate' => $match->due_date?->format('M j, Y') ?? __('Due on delivery'),
        ];
    }

    private function populateForCharge(Charge $charge): void
    {
        $this->resetValidation();
        $this->chargeId = $charge->id;
        $this->invoiceNumber = $charge->invoice_number ?? '';
        $this->hadInitialNumber = $this->invoiceNumber !== '';
        $this->paymentSummary = implode(' · ', [
            $charge->purchase->title,
            $charge->purchase->client->displayName(),
            Currency::format($charge->amount_minor, $charge->currency),
            $charge->due_date !== null ? __('Due').' '.$charge->due_date->format('M j, Y') : __('Due on delivery'),
        ]);
        unset($this->suggestedNumber, $this->duplicateMatch);
    }

    private function workspace(): ?Workspace
    {
        return app(CurrentWorkspace::class)->get();
    }
};
?>

<x-ui.bottom-sheet wire:model="open" :flush="true" class="md:max-w-md">
    <form wire:submit="save" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-border-subtle px-5 py-4 sm:px-6">
            <x-ui.heading size="lg">{{ __('Invoice number') }}</x-ui.heading>
            @if ($paymentSummary !== '')
                <p class="mt-1 truncate text-xs text-ink-muted">{{ $paymentSummary }}</p>
            @endif
        </div>

        <div class="flex-1 space-y-3 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5">
            <x-ui.input
                name="invoiceNumber"
                wire:model.live.debounce.200ms="invoiceNumber"
                :label="__('Invoice number')"
                :placeholder="$this->suggestedNumber ?? '2026-041'"
                maxlength="50"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                autofocus
            />

            @if (trim($invoiceNumber) === '' && $this->suggestedNumber !== null)
                <div>
                    <button
                        type="button"
                        wire:click="useSuggestion"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-full border border-border-subtle bg-surface-subtle px-3 text-xs font-medium text-ink transition-colors hover:bg-zinc-200 dark:hover:bg-zinc-700"
                    >
                        <span>{{ __('Use :next', ['next' => $this->suggestedNumber]) }}</span>
                    </button>
                </div>
            @endif

            @if ($this->duplicateMatch !== null)
                <p class="text-xs font-medium text-status-due-today-text">
                    {{ __('Already used for :title (:date). Save anyway?', ['title' => $this->duplicateMatch['title'], 'date' => $this->duplicateMatch['dueDate']]) }}
                </p>
            @endif
        </div>

        <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-border-subtle bg-surface-subtle/60 px-5 py-3.5 sm:px-6">
            <div>
                @if ($hadInitialNumber)
                    <x-ui.button type="button" size="sm" variant="ghost" wire:click="removeNumber">
                        {{ __('Remove number') }}
                    </x-ui.button>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-ui.button type="button" variant="ghost" wire:click="$set('open', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save') }}</x-ui.button>
            </div>
        </div>
    </form>
</x-ui.bottom-sheet>
