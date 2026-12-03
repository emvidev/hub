@props([
    'rows' => 4,
])
<div {{ $attributes->class(['divide-y divide-border-subtle']) }} aria-hidden="true">
    @for ($i = 0; $i < $rows; $i++)
        <div class="flex items-center justify-between gap-4 px-4 py-3.5 sm:px-5">
            <div class="min-w-0 flex-1 space-y-2">
                <div class="h-4 w-44 animate-pulse rounded bg-surface-subtle"></div>
                <div class="h-3 w-28 animate-pulse rounded bg-surface-subtle"></div>
            </div>
            <div class="flex shrink-0 flex-col items-end space-y-2">
                <div class="h-4 w-20 animate-pulse rounded bg-surface-subtle"></div>
                <div class="h-5 w-16 animate-pulse rounded-full bg-surface-subtle"></div>
            </div>
        </div>
    @endfor
</div>
