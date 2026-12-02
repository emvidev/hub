@props([
    'level' => 2,
    'size' => 'md',
])

@php
    $tag = 'h'.min(6, max(1, (int) $level));
    $sizeClasses = match ($size) {
        'xl' => 'text-2xl font-semibold tracking-tight sm:text-3xl',
        'lg' => 'text-base font-semibold tracking-tight',
        default => 'text-sm font-semibold',
    };
@endphp

<{{ $tag }} {{ $attributes->class(['text-zinc-950 dark:text-white', $sizeClasses]) }}>{{ $slot }}</{{ $tag }}>
