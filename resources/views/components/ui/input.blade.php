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
        <input id="{{ $fieldId }}" @if ($name) name="{{ $name }}" @endif type="{{ $type }}" {{ $attributes->except(['name', 'class'])->class(['min-h-10 w-full rounded-lg border border-zinc-300 bg-white py-2 text-sm text-zinc-900 shadow-xs outline-none transition-colors duration-150 placeholder:text-zinc-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:placeholder:text-zinc-500 dark:focus:border-indigo-400 dark:focus:ring-indigo-500/25', 'pl-9' => $icon, 'px-3' => ! $icon]) }}>
    </div>
    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
