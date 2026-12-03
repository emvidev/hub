@props([
    'label' => null,
    'name' => null,
    'type' => 'text',
    'viewable' => false,
    'passwordrules' => null,
    'icon' => null,
])

@php($fieldId = $name ?: 'field-'.\Illuminate\Support\Str::random(8))

<div {{ $attributes->only(['class'])->class(['grid gap-1.5']) }}>
    @if ($label)
        <label for="{{ $fieldId }}" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    @endif
    <div class="relative">
        @if ($icon)<x-ui.icon :name="$icon" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-zinc-400" />@endif
        <input id="{{ $fieldId }}" @if ($name) name="{{ $name }}" @endif type="{{ $type }}" {{ $attributes->except(['name', 'class'])->class(['min-h-11 w-full rounded-xl border border-[var(--color-border-subtle)] bg-[var(--color-surface)] py-2 text-base sm:text-sm text-[var(--color-ink)] shadow-xs outline-none transition-colors duration-150 placeholder:text-zinc-400 focus:border-[var(--color-accent)] focus:ring-2 focus:ring-[var(--color-accent)]/20 dark:placeholder:text-zinc-500', 'pl-9' => $icon, 'px-3' => ! $icon]) }}>
    </div>
    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
