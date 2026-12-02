@props([
    'label' => null,
    'description' => null,
    'id' => null,
])

@php($switchId = $id ?: 'switch-'.\Illuminate\Support\Str::random(8))

<label for="{{ $switchId }}" class="flex cursor-pointer items-start justify-between gap-4">
    <span class="min-w-0">
        @if ($label)
            <span class="block text-sm font-medium text-zinc-950 dark:text-white">{{ $label }}</span>
        @endif
        @if ($description)
            <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $description }}</span>
        @endif
    </span>
    <span class="relative inline-flex shrink-0 items-center pt-0.5">
        <input id="{{ $switchId }}" type="checkbox" {{ $attributes->merge(['class' => 'peer sr-only']) }} />
        <span class="h-5 w-9 rounded-full bg-zinc-200 transition-colors duration-150 peer-checked:bg-indigo-600 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500 peer-focus-visible:ring-offset-2 dark:bg-zinc-700 dark:peer-checked:bg-indigo-500 dark:peer-focus-visible:ring-offset-zinc-900"></span>
        <span class="pointer-events-none absolute left-0.5 top-1 size-4 rounded-full bg-white shadow-xs transition-transform duration-150 peer-checked:translate-x-4"></span>
    </span>
</label>
