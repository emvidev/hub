@props([
    'heading' => '',
    'subheading' => '',
])

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6 lg:p-10">
    <header class="flex flex-col gap-1.5">
        <x-ui.heading size="xl" level="1">{{ __('Settings') }}</x-ui.heading>
        <x-ui.text>{{ __('Manage your workspace, account profile, security, and appearance.') }}</x-ui.text>
    </header>

    <nav class="flex gap-1 overflow-x-auto border-b border-zinc-200 dark:border-zinc-800" aria-label="{{ __('Settings navigation') }}">
        @foreach ([
            ['workspace.settings', 'workspace.*', 'Workspace', 'building'],
            ['settings.reminders', 'settings.reminders*', 'Reminders', 'bell'],
            ['settings.data', 'settings.data*', 'Data', 'database'],
            ['profile.edit', 'profile.*', 'Profile', 'user'],
            ['security.edit', 'security.*', 'Security', 'shield-halved'],
            ['appearance.edit', 'appearance.*', 'Appearance', 'palette'],
        ] as [$route, $activeRoute, $label, $icon])
            <a href="{{ route($route) }}" wire:navigate @class([
                'inline-flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium transition-colors duration-150',
                'border-indigo-600 text-indigo-600 dark:border-indigo-400 dark:text-indigo-400' => request()->routeIs($activeRoute),
                'border-transparent text-zinc-600 hover:border-zinc-300 hover:text-zinc-950 dark:text-zinc-400 dark:hover:border-zinc-700 dark:hover:text-white' => ! request()->routeIs($activeRoute),
            ])>
                <x-ui.icon :name="$icon" class="w-4 shrink-0" />
                <span>{{ __($label) }}</span>
            </a>
        @endforeach
    </nav>

    <section class="min-w-0 overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <header class="border-b border-zinc-200 px-6 py-5 dark:border-zinc-800">
            <x-ui.heading size="lg" level="2">{{ $heading }}</x-ui.heading>
            @if ($subheading !== '')
                <x-ui.text class="mt-1 max-w-2xl">{{ $subheading }}</x-ui.text>
            @endif
        </header>
        <div class="p-6">
            {{ $slot }}
        </div>
    </section>
</div>
