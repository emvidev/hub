@props([
    'size' => 'base',
    'color' => null,
    'variant' => null,
])

<p {{ $attributes->class(['text-sm leading-6 text-zinc-600 dark:text-zinc-400', 'text-xs' => $size === 'xs', 'text-base' => $size === 'lg', 'text-red-600 dark:text-red-400' => $color === 'red']) }}>{{ $slot }}</p>
