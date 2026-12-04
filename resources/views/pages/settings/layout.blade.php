@props([
    'heading' => '',
    'subheading' => '',
])

<div class="mx-auto flex w-full max-w-6xl flex-col gap-5 p-4 sm:p-6 lg:gap-6 lg:p-8">
    <header class="hidden flex-col gap-1 lg:flex">
        <x-ui.heading size="xl" level="1">{{ __('Settings') }}</x-ui.heading>
        <x-ui.text>{{ __('Manage your workspace, account profile, security, and appearance.') }}</x-ui.text>
    </header>

    {{-- Mobile scrollable chip row --}}
    <nav class="sticky top-14 z-20 -mx-4 flex gap-1.5 overflow-x-auto border-b border-border-subtle bg-canvas/95 px-4 py-2.5 backdrop-blur md:hidden" aria-label="{{ __('Settings navigation') }}">
        @foreach ([
            ['workspace.settings', 'workspace.*', 'Workspace', 'building'],
            ['settings.reminders', 'settings.reminders*', 'Reminders', 'bell'],
            ['settings.invoices', 'settings.invoices*', 'Invoices', 'file-lines'],
            ['settings.plan', 'settings.plan*', 'Plan', 'layer-group'],
            ['settings.data', 'settings.data*', 'Data', 'database'],
            ['profile.edit', 'profile.*', 'Profile', 'user'],
            ['security.edit', 'security.*', 'Security', 'shield-halved'],
            ['appearance.edit', 'appearance.*', 'Appearance', 'palette'],
        ] as [$route, $activeRoute, $label, $icon])
            @php($active = request()->routeIs($activeRoute))
            <a href="{{ route($route) }}" wire:navigate @if ($active) aria-current="page" @endif @class([
                'inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full px-3.5 text-xs font-medium transition-colors duration-150',
                'bg-accent text-accent-foreground' => $active,
                'border border-border-subtle bg-surface text-ink-muted hover:text-ink' => ! $active,
            ])>
                <x-ui.icon :name="$icon" class="w-3.5 shrink-0" />
                <span>{{ __($label) }}</span>
            </a>
        @endforeach
    </nav>

    {{-- Desktop underline tabs (md+) --}}
    <nav class="hidden gap-1 overflow-x-auto border-b border-border-subtle md:flex" aria-label="{{ __('Settings navigation') }}">
        @foreach ([
            ['workspace.settings', 'workspace.*', 'Workspace', 'building'],
            ['settings.reminders', 'settings.reminders*', 'Reminders', 'bell'],
            ['settings.invoices', 'settings.invoices*', 'Invoices', 'file-lines'],
            ['settings.plan', 'settings.plan*', 'Plan', 'layer-group'],
            ['settings.data', 'settings.data*', 'Data', 'database'],
            ['profile.edit', 'profile.*', 'Profile', 'user'],
            ['security.edit', 'security.*', 'Security', 'shield-halved'],
            ['appearance.edit', 'appearance.*', 'Appearance', 'palette'],
        ] as [$route, $activeRoute, $label, $icon])
            @php($active = request()->routeIs($activeRoute))
            <a href="{{ route($route) }}" wire:navigate @if ($active) aria-current="page" @endif @class([
                'inline-flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors duration-150',
                'border-ink text-ink' => $active,
                'border-transparent text-ink-muted hover:border-border-subtle hover:text-ink' => ! $active,
            ])>
                <x-ui.icon :name="$icon" class="w-4 shrink-0" />
                <span>{{ __($label) }}</span>
            </a>
        @endforeach
    </nav>

    <x-ui.card :flush="true" class="min-w-0">
        <header class="border-b border-border-subtle px-5 py-4 sm:px-6 sm:py-5">
            <x-ui.heading size="lg" level="2">{{ $heading }}</x-ui.heading>
            @if ($subheading !== '')
                <x-ui.text class="mt-1 max-w-2xl">{{ $subheading }}</x-ui.text>
            @endif
        </header>
        <div class="p-5 sm:p-6">
            {{ $slot }}
        </div>
    </x-ui.card>
</div>
