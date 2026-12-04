@props([
    'charge',
    'invoiceRemindersEnabled' => false,
    'today' => null,
])
@php
    $isVoided = $charge->voided_at !== null;
    $hasNumber = is_string($charge->invoice_number) && $charge->invoice_number !== '';
    $promptDueSoon = ! $isVoided
        && ! $hasNumber
        && $invoiceRemindersEnabled
        && $charge->paid_at === null
        && $today !== null
        && $charge->due_date !== null
        && $charge->due_date->lte($today->addDays(7));
@endphp

@if ($isVoided)
    @if ($hasNumber)
        <span class="inline-flex shrink-0 items-center whitespace-nowrap rounded-full bg-surface-subtle px-2.5 py-0.5 text-xs font-medium text-ink-muted">
            {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}
        </span>
    @endif
@elseif ($hasNumber)
    <button
        type="button"
        x-on:click="Livewire.dispatch('open-invoice-editor', { chargeId: @js($charge->id) })"
        class="inline-flex min-h-7 shrink-0 items-center whitespace-nowrap rounded-full bg-surface-subtle px-2.5 py-0.5 text-xs font-medium text-ink-muted transition-colors hover:text-ink"
    >
        {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}
    </button>
@elseif ($promptDueSoon)
    <button
        type="button"
        x-on:click="Livewire.dispatch('open-invoice-editor', { chargeId: @js($charge->id) })"
        class="inline-flex min-h-7 shrink-0 items-center whitespace-nowrap rounded-full bg-status-due-today-bg px-2.5 py-0.5 text-xs font-medium text-status-due-today-text transition-opacity hover:opacity-90"
    >
        {{ __('Add invoice no.') }}
    </button>
@else
    <button
        type="button"
        x-on:click="Livewire.dispatch('open-invoice-editor', { chargeId: @js($charge->id) })"
        class="inline-flex min-h-7 shrink-0 items-center whitespace-nowrap text-xs font-medium text-ink-muted underline decoration-border-subtle underline-offset-4 transition-colors hover:text-ink hover:decoration-ink"
    >
        {{ __('Add invoice no.') }}
    </button>
@endif
