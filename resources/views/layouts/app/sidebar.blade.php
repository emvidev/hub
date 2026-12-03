<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div x-data="{ sidebarOpen: false }" class="min-h-screen lg:flex">
            <div x-show="sidebarOpen" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-black/50 lg:hidden" @click="sidebarOpen = false"></div>
            <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" class="fixed inset-y-0 left-0 z-50 flex w-68 shrink-0 flex-col border-r border-zinc-200 bg-white transition-transform duration-200 ease-[cubic-bezier(0.22,1,0.36,1)] dark:border-zinc-800 dark:bg-zinc-900 lg:sticky lg:top-0 lg:h-dvh lg:translate-x-0">
                <div class="flex h-16 shrink-0 items-center justify-between border-b border-zinc-200 px-5 dark:border-zinc-800">
                    @php $sidebarWorkspace = app(\App\Services\CurrentWorkspace::class)->get(); @endphp
                    @if ($sidebarWorkspace?->logoUrl())
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                            <img src="{{ $sidebarWorkspace->logoUrl() }}" alt="{{ $sidebarWorkspace->name }}" class="h-8 max-w-24 shrink-0 rounded object-contain" />
                            <span class="truncate text-sm font-semibold text-zinc-950 dark:text-white">{{ $sidebarWorkspace->name }}</span>
                        </a>
                    @else
                        <x-app-logo href="{{ route('dashboard') }}" wire:navigate />
                    @endif
                    <button type="button" class="rounded-lg p-2 text-zinc-500 transition-colors duration-150 hover:bg-zinc-100 lg:hidden dark:hover:bg-zinc-800" @click="sidebarOpen = false" aria-label="{{ __('Close menu') }}"><x-ui.icon name="xmark" /></button>
                </div>
                <nav class="flex flex-1 flex-col overflow-y-auto p-3.5" aria-label="{{ __('Main navigation') }}">
                    <div class="space-y-1">
                        @foreach ([
                            ['dashboard', 'dashboard', 'Dashboard', 'house'],
                            ['clients.index', 'clients.*', 'Clients', 'users'],
                            ['purchases.index', 'purchases.*', 'Purchases', 'file-lines'],
                            ['catalog.index', 'catalog.*', 'Catalog', 'tag'],
                        ] as [$route, $activeRoute, $label, $icon])
                            <a href="{{ route($route) }}" wire:navigate @class([
                                'flex items-center rounded-lg px-3 py-2.5 text-sm font-medium transition-colors duration-150',
                                'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' => request()->routeIs($activeRoute),
                                'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white' => ! request()->routeIs($activeRoute),
                            ])><x-ui.icon :name="$icon" class="mr-3 w-4 text-center" />{{ __($label) }}</a>
                        @endforeach
                    </div>

                    <div class="mt-auto border-t border-zinc-200 pt-3 dark:border-zinc-800">
                        <a href="{{ route('workspace.settings') }}" wire:navigate @class([
                            'flex items-center rounded-lg px-3 py-2.5 text-sm font-medium transition-colors duration-150',
                            'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' => request()->routeIs(['workspace.settings', 'settings.reminders', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit']),
                            'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white' => ! request()->routeIs(['workspace.settings', 'settings.reminders', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit']),
                        ])><x-ui.icon name="gear" class="mr-3 w-4 text-center" />{{ __('Settings') }}</a>
                    </div>
                </nav>
                <div class="border-t border-zinc-200 p-3.5 dark:border-zinc-800">
                    <div class="flex items-center justify-between gap-2.5 rounded-lg px-2 py-1.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                {{ auth()->user()->initials() }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ auth()->user()->email }}</p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                            @csrf
                            <button type="submit" title="{{ __('Log out') }}" aria-label="{{ __('Log out') }}" class="flex size-8 items-center justify-center rounded-lg text-zinc-500 transition-colors duration-150 hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-white">
                                <x-ui.icon name="right-from-bracket" />
                            </button>
                        </form>
                    </div>
                </div>
            </aside>
            <main class="min-w-0 flex-1">
                <header class="sticky top-0 z-30 flex h-16 items-center border-b border-zinc-200 bg-white/90 px-4 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90 lg:hidden">
                    <button type="button" class="rounded-lg p-2 transition-colors duration-150 hover:bg-zinc-100 dark:hover:bg-zinc-800" @click="sidebarOpen = true" aria-label="{{ __('Open menu') }}"><x-ui.icon name="bars" /></button>
                    <span class="ml-3 font-semibold text-zinc-950 dark:text-white">{{ config('app.name', 'Hub') }}</span>
                </header>
                {{ $slot }}
            </main>
        </div>
        <x-ui.confirm-modal />
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
