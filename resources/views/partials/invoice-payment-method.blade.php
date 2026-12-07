@php
    $bankInstructions = $this->workspace()->payment_instructions;
    $hasBankInstructions = is_string($bankInstructions) && trim($bankInstructions) !== '';
    $acceptsLinks = (bool) $this->workspace()->accepts_payment_links;
    $effectiveMethod = $acceptsLinks ? $invoicePaymentMethod : \App\Models\Charge::PAYMENT_METHOD_BANK;
@endphp
<div class="space-y-2.5 rounded-xl border border-border-subtle p-3.5">
    @if ($acceptsLinks)
        <p class="text-xs font-medium text-ink">{{ __('How should the client pay?') }}</p>

        <div class="grid grid-cols-2 gap-1 rounded-lg border border-border-subtle bg-surface-subtle p-1" role="radiogroup" aria-label="{{ __('How should the client pay?') }}">
            <button
                type="button"
                wire:click="$set('invoicePaymentMethod', 'bank')"
                aria-pressed="{{ $effectiveMethod === 'bank' ? 'true' : 'false' }}"
                @class([
                    'rounded-md px-2.5 py-1.5 text-xs font-semibold transition-all',
                    'bg-surface text-ink shadow-xs dark:bg-surface-elevated' => $effectiveMethod === 'bank',
                    'text-ink-muted hover:text-ink' => $effectiveMethod !== 'bank',
                ])
            >
                {{ __('Bank transfer') }}
            </button>
            <button
                type="button"
                wire:click="$set('invoicePaymentMethod', 'link')"
                aria-pressed="{{ $effectiveMethod === 'link' ? 'true' : 'false' }}"
                @class([
                    'rounded-md px-2.5 py-1.5 text-xs font-semibold transition-all',
                    'bg-surface text-ink shadow-xs dark:bg-surface-elevated' => $effectiveMethod === 'link',
                    'text-ink-muted hover:text-ink' => $effectiveMethod !== 'link',
                ])
            >
                {{ __('Payment link') }}
            </button>
        </div>
    @endif

    @if ($effectiveMethod === 'bank')
        @if ($hasBankInstructions)
            <div class="space-y-1 text-xs">
                <p class="whitespace-pre-line rounded-lg bg-surface-subtle/70 p-2.5 text-ink">{{ trim((string) $bankInstructions) }}</p>
                <a href="{{ route('settings.invoices') }}" wire:navigate class="inline-block font-medium text-ink-muted underline hover:text-ink">
                    {{ __('Edit in Settings → Invoices') }}
                </a>
            </div>
        @else
            <x-ui.callout color="amber" :heading="__('No bank details yet')">
                {{ __('Add your bank details so clients know where to pay.') }}
                <a href="{{ route('settings.invoices') }}" wire:navigate class="ml-1 font-medium underline">
                    {{ __('Edit in Settings → Invoices') }}
                </a>
            </x-ui.callout>
        @endif
    @else
        <div class="space-y-1">
            <x-ui.input
                name="invoicePaymentLink"
                wire:model="invoicePaymentLink"
                type="url"
                :label="__('Payment link (https)')"
                placeholder="https://pay.example.com/inv-001"
                maxlength="500"
                required
            />
        </div>
    @endif
</div>
