@props([
    'label',
    'amountMinor' => 0,
    'currency' => 'USD',
    'subline' => null,
    'href' => null,
    'tone' => 'default',
])

@php
    $amountColor = match ($tone) {
        'overdue' => 'text-[var(--color-status-overdue-text)]',
        'due_today' => 'text-[var(--color-status-due-today-text)]',
        'accent' => 'text-[var(--color-accent)]',
        default => 'text-[var(--color-ink)]',
    };

    $cardClasses = 'group flex min-w-0 flex-col justify-between rounded-2xl border border-[var(--color-border-subtle)] bg-[var(--color-surface)] p-4 sm:p-5 shadow-[var(--shadow-card)] transition-colors duration-150 hover:border-zinc-300 dark:hover:border-zinc-700';
@endphp

@if ($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class([$cardClasses]) }}>
        <p class="text-xs font-medium text-[var(--color-ink-muted)] sm:text-sm">{{ $label }}</p>
        <p class="mt-2 text-lg font-semibold leading-tight tracking-tight tabular-nums sm:text-xl 2xl:text-2xl {{ $amountColor }}">
            <x-ui.money :amount-minor="$amountMinor" :currency="$currency" class="!whitespace-normal break-words" />
        </p>
        @if ($subline)
            <p class="mt-1.5 text-xs text-[var(--color-ink-muted)] tabular-nums">{{ $subline }}</p>
        @endif
    </a>
@else
    <div {{ $attributes->class([$cardClasses]) }}>
        <p class="text-xs font-medium text-[var(--color-ink-muted)] sm:text-sm">{{ $label }}</p>
        <p class="mt-2 text-lg font-semibold leading-tight tracking-tight tabular-nums sm:text-xl 2xl:text-2xl {{ $amountColor }}">
            <x-ui.money :amount-minor="$amountMinor" :currency="$currency" class="!whitespace-normal break-words" />
        </p>
        @if ($subline)
            <p class="mt-1.5 text-xs text-[var(--color-ink-muted)] tabular-nums">{{ $subline }}</p>
        @endif
    </div>
@endif
