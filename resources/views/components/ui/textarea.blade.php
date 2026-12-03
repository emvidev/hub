@props([
    'label' => null,
    'name' => null,
    'rows' => 3,
])

@php($fieldId = $name ?: 'field-'.\Illuminate\Support\Str::random(8))

<div {{ $attributes->only(['class'])->class(['grid gap-1.5']) }}>
    @if ($label)
        <label for="{{ $fieldId }}" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    @endif
    <textarea id="{{ $fieldId }}" @if ($name) name="{{ $name }}" @endif rows="{{ $rows }}" {{ $attributes->except(['name', 'rows', 'class'])->class(['w-full rounded-xl border border-[var(--color-border-subtle)] bg-[var(--color-surface)] px-3 py-2.5 text-base sm:text-sm text-[var(--color-ink)] shadow-xs outline-none transition-colors duration-150 placeholder:text-zinc-400 focus:border-[var(--color-accent)] focus:ring-2 focus:ring-[var(--color-accent)]/20 dark:placeholder:text-zinc-500']) }}>{{ $slot }}</textarea>
    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
