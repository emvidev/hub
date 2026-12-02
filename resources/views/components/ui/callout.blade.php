@props([
    'icon' => null,
    'heading' => null,
    'color' => 'red',
    'variant' => null,
])

@php
    $tone = $variant === 'danger' ? 'red' : $color;
    $toneClasses = match ($tone) {
        'amber' => 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200',
        'blue' => 'border-indigo-200 bg-indigo-50 text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-200',
        'green' => 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-200',
        default => 'border-red-200 bg-red-50 text-red-800 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200',
    };
@endphp

<div {{ $attributes->class(['rounded-lg border p-4 text-sm', $toneClasses]) }} role="alert">
    <div class="flex gap-3">
        @if ($icon)<x-ui.icon :name="$icon" class="mt-0.5 shrink-0" />@endif
        <div>
            @if ($heading)<p class="font-semibold">{{ $heading }}</p>@endif
            {{ $slot }}
        </div>
    </div>
</div>
