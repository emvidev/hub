@props([
    'title' => null,
    'flush' => false,
])

@php($model = $attributes->wire('model')->value())

<div
    x-cloak
    @if ($model)
        x-show="$wire.{{ $model }}"
        x-on:keydown.escape.window="$wire.set('{{ $model }}', false)"
    @else
        x-show="false"
    @endif
    class="fixed inset-0 z-50 flex items-end justify-center p-0 md:items-center md:p-4"
    role="dialog"
    aria-modal="true"
>
    <button
        type="button"
        class="absolute inset-0 bg-black/60"
        aria-label="{{ __('Close dialog') }}"
        @if ($model) x-on:click="$wire.set('{{ $model }}', false)" @endif
    ></button>

    <div {{ $attributes->except(['wire:model', 'flush'])->class([
        'relative z-10 flex w-full max-w-lg flex-col overflow-hidden border border-[var(--color-border-subtle)] bg-[var(--color-surface)] shadow-[var(--shadow-sheet)]',
        'max-h-[90dvh] rounded-t-[var(--radius-sheet)] pb-[env(safe-area-inset-bottom)] md:max-h-[85vh] md:rounded-2xl md:pb-0',
        'p-0' => $flush,
        'p-5 sm:p-6' => ! $flush,
    ]) }}>
        <div class="mx-auto mt-2.5 mb-1 h-1 w-10 shrink-0 rounded-full bg-zinc-300 md:hidden dark:bg-zinc-700" aria-hidden="true"></div>

        @if ($title)
            <h2 class="mb-4 text-lg font-semibold text-[var(--color-ink)]">{{ $title }}</h2>
        @endif

        {{ $slot }}
    </div>
</div>
