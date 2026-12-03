@props([
    'title',
    'subtitle' => null,
    'href' => null,
    'amountMinor' => null,
    'currency' => 'USD',
    'status' => null,
    'statusLabel' => null,
    'settled' => false,
])

<div {{ $attributes->class([
    'flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5',
    'animate-hub-settle' => $settled,
]) }}>
    <div class="flex min-w-0 items-start justify-between gap-3 sm:flex-1 sm:items-center">
        <div class="min-w-0 flex-1">
            @if ($href)
                <a href="{{ $href }}" wire:navigate class="block truncate text-sm font-medium text-ink hover:text-accent">
                    {{ $title }}
                </a>
            @else
                <p class="truncate text-sm font-medium text-ink">{{ $title }}</p>
            @endif

            @if ($subtitle)
                <p class="mt-0.5 truncate text-xs text-ink-muted">{{ $subtitle }}</p>
            @endif
        </div>

        <div class="flex shrink-0 flex-col items-end gap-1 text-right">
            @if ($amountMinor !== null)
                <span class="text-sm font-semibold tabular-nums text-ink">
                    <x-ui.money :amount-minor="$amountMinor" :currency="$currency" />
                </span>
            @endif
            @if ($status)
                <x-ui.status-pill :status="$status" :label="$statusLabel" />
            @endif
        </div>
    </div>

    @if (isset($actions) && $actions->isNotEmpty())
        <div class="flex shrink-0 items-center justify-end gap-2">
            {{ $actions }}
        </div>
    @endif
</div>
