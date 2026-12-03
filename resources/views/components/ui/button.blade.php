@props([
    'type' => 'button',
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'icon' => null,
])

@php
    $variantClasses = match ($variant) {
        'danger' => 'bg-red-600 text-white hover:bg-red-700 focus-visible:ring-red-500',
        'ghost' => 'bg-transparent text-ink-muted hover:bg-surface-subtle hover:text-ink',
        'outline' => 'border border-border-subtle bg-surface text-ink hover:bg-surface-subtle',
        'filled' => 'bg-surface-subtle text-ink hover:bg-zinc-200 dark:hover:bg-zinc-700',
        default => 'bg-accent text-accent-foreground shadow-xs hover:bg-accent-hover focus-visible:ring-accent',
    };

    $sizeClasses = match ($size) {
        'sm' => 'min-h-10 sm:min-h-8 px-3 text-xs',
        'icon' => 'size-11 sm:size-9 p-0',
        default => 'min-h-11 px-4 text-sm',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class(['inline-flex items-center justify-center gap-2 rounded-xl font-medium transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-canvas', $variantClasses, $sizeClasses]) }}>
        @if ($icon)<x-ui.icon :name="$icon" />@endif{{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class(['inline-flex items-center justify-center gap-2 rounded-xl font-medium transition-colors duration-150 ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-canvas disabled:pointer-events-none disabled:opacity-50', $variantClasses, $sizeClasses]) }}>
        @if ($icon)<x-ui.icon :name="$icon" />@endif{{ $slot }}
    </button>
@endif
