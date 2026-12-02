@props(['color' => 'zinc', 'size' => 'md'])

@php
    $colorClasses = match ($color) {
        'green' => 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-600/20 dark:bg-emerald-950/60 dark:text-emerald-300 dark:ring-emerald-500/25',
        'red' => 'bg-red-50 text-red-700 ring-1 ring-inset ring-red-600/20 dark:bg-red-950/60 dark:text-red-300 dark:ring-red-500/25',
        'amber' => 'bg-amber-50 text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-950/60 dark:text-amber-300 dark:ring-amber-500/25',
        'blue' => 'bg-indigo-50 text-indigo-700 ring-1 ring-inset ring-indigo-600/20 dark:bg-indigo-950/60 dark:text-indigo-300 dark:ring-indigo-500/25',
        default => 'bg-zinc-100 text-zinc-700 ring-1 ring-inset ring-zinc-500/15 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-600/25',
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center rounded-md font-medium', 'px-2 py-0.5 text-xs' => $size === 'sm', 'px-2.5 py-0.5 text-xs' => $size !== 'sm', $colorClasses]) }}>{{ $slot }}</span>
