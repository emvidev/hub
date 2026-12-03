<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[var(--color-canvas)] text-[var(--color-ink)] antialiased">
        @php
            $sidebarWorkspace = app(\App\Services\CurrentWorkspace::class)->get();
            $isHome = request()->routeIs('dashboard');
            $backRoute = match (true) {
                request()->routeIs('clients.show') => route('clients.index'),
                request()->routeIs('purchases.show') => route('purchases.index'),
                request()->routeIs('catalog.show') => route('catalog.index'),
                default => null,
            };
            $mobileTitle = $title ?? ($isHome ? ($sidebarWorkspace?->name ?? __('Dashboard')) : config('app.name', 'Hub'));
            $isMoreActive = request()->routeIs(['catalog.*', 'workspace.settings', 'settings.reminders', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit']);
        @endphp

        <div x-data="{ moreOpen: false }" class="min-h-screen lg:flex">
            {{-- Desktop Sidebar (lg+) --}}
            <aside class="hidden lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-68 lg:shrink-0 lg:flex-col lg:border-r lg:border-[var(--color-border-subtle)] lg:bg-[var(--color-surface)]">
                <div class="flex h-16 shrink-0 items-center justify-between border-b border-[var(--color-border-subtle)] px-5">
                    @if ($sidebarWorkspace?->logoUrl())
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                            <img src="{{ $sidebarWorkspace->logoUrl() }}" alt="{{ $sidebarWorkspace->name }}" class="h-8 max-w-24 shrink-0 rounded object-contain" />
                            <span class="truncate text-sm font-semibold text-[var(--color-ink)]">{{ $sidebarWorkspace->name }}</span>
                        </a>
                    @else
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                            <x-app-logo-icon class="size-7 shrink-0 text-[var(--color-accent)]" />
                            <span class="truncate text-sm font-semibold text-[var(--color-ink)]">{{ $sidebarWorkspace?->name ?? config('app.name', 'Hub') }}</span>
                        </a>
                    @endif
                </div>

                <nav class="flex flex-1 flex-col overflow-y-auto p-3.5" aria-label="{{ __('Main navigation') }}">
                    <div class="space-y-1">
                        @foreach ([
                            ['dashboard', 'dashboard', 'Home', 'house'],
                            ['purchases.index', 'purchases.*', 'Purchases', 'file-lines'],
                            ['clients.index', 'clients.*', 'Clients', 'users'],
                            ['catalog.index', 'catalog.*', 'Catalog', 'tag'],
                        ] as [$route, $activeRoute, $label, $icon])
                            @php($active = request()->routeIs($activeRoute))
                            <a
                                href="{{ route($route) }}"
                                wire:navigate
                                @if ($active) aria-current="page" @endif
                                @class([
                                    'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                    'bg-[var(--color-status-upcoming-bg)] text-[var(--color-status-upcoming-text)]' => $active,
                                    'text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-ink)]' => ! $active,
                                ])
                            >
                                <x-ui.icon :name="$icon" class="mr-3 w-4 text-center" />
                                <span>{{ __($label) }}</span>
                            </a>
                        @endforeach
                    </div>

                    <div class="mt-auto border-t border-[var(--color-border-subtle)] pt-3">
                        @php($settingsActive = request()->routeIs(['workspace.settings', 'settings.reminders', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit']))
                        <a
                            href="{{ route('workspace.settings') }}"
                            wire:navigate
                            @if ($settingsActive) aria-current="page" @endif
                            @class([
                                'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                'bg-[var(--color-status-upcoming-bg)] text-[var(--color-status-upcoming-text)]' => $settingsActive,
                                'text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-ink)]' => ! $settingsActive,
                            ])
                        >
                            <x-ui.icon name="gear" class="mr-3 w-4 text-center" />
                            <span>{{ __('Settings') }}</span>
                        </a>
                    </div>
                </nav>

                <div class="border-t border-[var(--color-border-subtle)] p-3.5">
                    <div class="flex items-center justify-between gap-2.5 rounded-xl px-2 py-1.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-[var(--color-surface-subtle)] text-xs font-semibold text-[var(--color-ink)]">
                                {{ auth()->user()->initials() }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-[var(--color-ink)]">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-[var(--color-ink-muted)]">{{ auth()->user()->email }}</p>
                            </div>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                            @csrf
                            <button type="submit" title="{{ __('Log out') }}" aria-label="{{ __('Log out') }}" class="flex size-9 items-center justify-center rounded-lg text-[var(--color-ink-muted)] transition-colors duration-150 hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-ink)]">
                                <x-ui.icon name="right-from-bracket" />
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            <main class="min-w-0 flex-1 pb-24 lg:pb-0">
                {{-- Mobile Top Bar (< lg) --}}
                <header class="sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-[var(--color-border-subtle)] bg-[var(--color-surface)]/95 px-4 backdrop-blur lg:hidden">
                    <div class="flex min-w-0 items-center gap-2.5">
                        @if ($backRoute)
                            <a href="{{ $backRoute }}" wire:navigate aria-label="{{ __('Back') }}" class="flex size-10 -ml-2 items-center justify-center rounded-xl text-[var(--color-ink-muted)] hover:bg-[var(--color-surface-subtle)] hover:text-[var(--color-ink)]">
                                <x-ui.icon name="arrow-left" />
                            </a>
                        @elseif ($isHome && $sidebarWorkspace?->logoUrl())
                            <img src="{{ $sidebarWorkspace->logoUrl() }}" alt="{{ $sidebarWorkspace->name }}" class="h-7 max-w-20 shrink-0 rounded object-contain" />
                        @endif
                        <span class="truncate text-base font-semibold text-[var(--color-ink)]">{{ $mobileTitle }}</span>
                    </div>
                </header>

                {{ $slot }}
            </main>

            {{-- Mobile Bottom Tab Bar (< lg) --}}
            <nav
                aria-label="{{ __('Mobile navigation') }}"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-[var(--color-border-subtle)] bg-[var(--color-surface)]/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
            >
                <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-center px-1">
                    <a
                        href="{{ route('dashboard') }}"
                        wire:navigate
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif
                        @class([
                            'flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-[var(--color-accent)]' => request()->routeIs('dashboard'),
                            'text-[var(--color-ink-muted)] hover:text-[var(--color-ink)]' => ! request()->routeIs('dashboard'),
                        ])
                    >
                        <x-ui.icon name="house" class="text-base" />
                        <span>{{ __('Home') }}</span>
                    </a>

                    <a
                        href="{{ route('purchases.index') }}"
                        wire:navigate
                        @if (request()->routeIs('purchases.*')) aria-current="page" @endif
                        @class([
                            'flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-[var(--color-accent)]' => request()->routeIs('purchases.*'),
                            'text-[var(--color-ink-muted)] hover:text-[var(--color-ink)]' => ! request()->routeIs('purchases.*'),
                        ])
                    >
                        <x-ui.icon name="file-lines" class="text-base" />
                        <span>{{ __('Purchases') }}</span>
                    </a>

                    <div class="flex items-center justify-center">
                        <button
                            type="button"
                            x-on:click="Livewire.dispatch('open-shell-create-purchase')"
                            aria-label="{{ __('New purchase') }}"
                            class="-mt-5 flex size-13 items-center justify-center rounded-full bg-[var(--color-accent)] text-[var(--color-accent-foreground)] shadow-lg transition-transform active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--color-accent)] focus-visible:ring-offset-2"
                        >
                            <x-ui.icon name="plus" class="text-lg" />
                        </button>
                    </div>

                    <a
                        href="{{ route('clients.index') }}"
                        wire:navigate
                        @if (request()->routeIs('clients.*')) aria-current="page" @endif
                        @class([
                            'flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-[var(--color-accent)]' => request()->routeIs('clients.*'),
                            'text-[var(--color-ink-muted)] hover:text-[var(--color-ink)]' => ! request()->routeIs('clients.*'),
                        ])
                    >
                        <x-ui.icon name="users" class="text-base" />
                        <span>{{ __('Clients') }}</span>
                    </a>

                    <button
                        type="button"
                        x-on:click="moreOpen = true"
                        @if ($isMoreActive) aria-current="page" @endif
                        @class([
                            'flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-[var(--color-accent)]' => $isMoreActive,
                            'text-[var(--color-ink-muted)] hover:text-[var(--color-ink)]' => ! $isMoreActive,
                        ])
                    >
                        <x-ui.icon name="ellipsis" class="text-base" />
                        <span>{{ __('More') }}</span>
                    </button>
                </div>
            </nav>

            {{-- Mobile "More" Bottom Sheet --}}
            <div
                x-cloak
                x-show="moreOpen"
                x-on:keydown.escape.window="moreOpen = false"
                class="fixed inset-0 z-50 flex items-end justify-center lg:hidden"
                role="dialog"
                aria-modal="true"
                aria-label="{{ __('More options') }}"
            >
                <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close menu') }}" x-on:click="moreOpen = false"></button>
                <div class="relative z-10 w-full rounded-t-[var(--radius-sheet)] border-t border-[var(--color-border-subtle)] bg-[var(--color-surface)] px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-[var(--shadow-sheet)]">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700" aria-hidden="true"></div>
                    <div class="space-y-1">
                        <a href="{{ route('catalog.index') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-[var(--color-ink)] hover:bg-[var(--color-surface-subtle)]">
                            <x-ui.icon name="tag" class="w-4 text-center text-[var(--color-ink-muted)]" />
                            <span>{{ __('Catalog') }}</span>
                        </a>
                        <a href="{{ route('workspace.settings') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-[var(--color-ink)] hover:bg-[var(--color-surface-subtle)]">
                            <x-ui.icon name="gear" class="w-4 text-center text-[var(--color-ink-muted)]" />
                            <span>{{ __('Settings') }}</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30">
                                <x-ui.icon name="right-from-bracket" class="w-4 text-center" />
                                <span>{{ __('Log out') }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <livewire:pages::purchases.create-form :listen-to-shell="true" />
        <x-ui.confirm-modal />
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
