@props([
    'title' => null,
    'name' => null,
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
    class="fixed inset-0 z-50 flex items-center justify-center overflow-y-auto p-4"
    role="dialog"
    aria-modal="true"
>
    <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close dialog') }}" @if ($model) x-on:click="$wire.set('{{ $model }}', false)" @endif></button>
    <div {{ $attributes->except(['wire:model', 'flush'])->class(['relative z-10 w-full max-w-lg rounded-2xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-900', 'flex max-h-[85vh] flex-col overflow-hidden p-0' => $flush, 'p-6' => ! $flush]) }}>
        @if ($title)
            <h2 class="mb-5 text-lg font-semibold text-zinc-950 dark:text-white">{{ $title }}</h2>
        @endif
        {{ $slot }}
    </div>
</div>
