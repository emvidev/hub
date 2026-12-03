@props([
    'icon' => 'file-lines',
    'title',
    'description' => null,
    'actionLabel' => null,
    'actionHref' => null,
])

<div {{ $attributes->class(['flex flex-col items-center justify-center rounded-2xl border border-dashed border-border-subtle bg-surface px-6 py-10 text-center']) }}>
    <div class="flex size-11 items-center justify-center rounded-full bg-surface-subtle text-ink-muted">
        <x-ui.icon :name="$icon" class="text-base" />
    </div>
    <h3 class="mt-3 text-base font-semibold text-ink">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 max-w-sm text-sm text-ink-muted">{{ $description }}</p>
    @endif
    @if ($actionLabel && $actionHref)
        <x-ui.button variant="primary" :href="$actionHref" wire:navigate class="mt-4">
            {{ $actionLabel }}
        </x-ui.button>
    @elseif ($slot->isNotEmpty())
        <div class="mt-4">
            {{ $slot }}
        </div>
    @endif
</div>
