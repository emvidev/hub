<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['noindex' => true])
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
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
            $inAdminMode = request()->routeIs('admin.*');
            $isMoreActive = request()->routeIs(['admin.*', 'catalog.*', 'workspace.settings', 'settings.reminders', 'settings.invoices*', 'settings.plan*', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit', 'feedback.*']);
        @endphp

        <div x-data="{ moreOpen: false }" class="min-h-screen lg:flex">
            {{-- Desktop Sidebar (lg+) --}}
            <aside class="hidden lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-68 lg:shrink-0 lg:flex-col lg:border-r lg:border-border-subtle lg:bg-surface">
                <div class="flex h-16 shrink-0 items-center justify-between border-b border-border-subtle px-5">
                    @if ($sidebarWorkspace?->logoUrl())
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                            <img src="{{ $sidebarWorkspace->logoUrl() }}" alt="{{ $sidebarWorkspace->name }}" class="h-8 max-w-24 shrink-0 rounded object-contain" />
                            <span class="truncate text-sm font-semibold text-ink">{{ $sidebarWorkspace->name }}</span>
                        </a>
                    @else
                        <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
                            <x-app-logo-icon class="size-7 shrink-0 text-accent" />
                            <span class="truncate text-sm font-semibold text-ink">{{ $sidebarWorkspace?->name ?? config('app.name', 'Hub') }}</span>
                        </a>
                    @endif
                </div>

                @if (auth()->user()?->isAppOwner() || \Illuminate\Support\Facades\Gate::allows('admin'))
                    <div class="px-3.5 pt-3">
                        @include('layouts.app.admin-switch', ['mobile' => false])
                    </div>
                @endif

                <nav class="flex flex-1 flex-col overflow-y-auto p-3.5" aria-label="{{ __('Main navigation') }}">
                    <div class="space-y-1">
                        @if ($inAdminMode)
                            @foreach ([
                                ['admin.dashboard', 'admin.dashboard', 'Dashboard', 'shield'],
                                ['admin.subscribers', 'admin.subscribers', 'Subscribers', 'users'],
                                ['admin.users', 'admin.users', 'Users', 'user'],
                                ['admin.payments', 'admin.payments', 'Payments', 'file-lines'],
                                ['admin.emails', 'admin.emails', 'Emails', 'envelope'],
                                ['admin.feedback', 'admin.feedback', 'Feedback', 'inbox'],
                                ['admin.log', 'admin.log', 'Admin log', 'clock'],
                            ] as [$route, $activeRoute, $label, $icon])
                                @php $active = request()->routeIs($activeRoute); @endphp
                                <a
                                    href="{{ route($route) }}"
                                    wire:navigate
                                    @if ($active) aria-current="page" @endif
                                    @class([
                                        'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                        'bg-violet-50 font-semibold text-violet-900 dark:bg-violet-950/60 dark:text-violet-100' => $active,
                                        'text-ink-muted hover:bg-surface-subtle hover:text-ink' => ! $active,
                                    ])
                                >
                                    <x-ui.icon :name="$icon" class="mr-3 w-4 text-center" />
                                    <span>{{ __($label) }}</span>
                                </a>
                            @endforeach
                        @else
                            @foreach ([
                                ['dashboard', 'dashboard', 'Home', 'house'],
                                ['purchases.index', 'purchases.*', 'Purchases', 'file-lines'],
                                ['clients.index', 'clients.*', 'Clients', 'users'],
                                ['catalog.index', 'catalog.*', 'Catalog', 'tag'],
                            ] as [$route, $activeRoute, $label, $icon])
                                @php $active = request()->routeIs($activeRoute); @endphp
                                <a
                                    href="{{ route($route) }}"
                                    wire:navigate
                                    @if ($active) aria-current="page" @endif
                                    @class([
                                        'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                        'bg-surface-subtle font-semibold text-ink' => $active,
                                        'text-ink-muted hover:bg-surface-subtle hover:text-ink' => ! $active,
                                    ])
                                >
                                    <x-ui.icon :name="$icon" class="mr-3 w-4 text-center" />
                                    <span>{{ __($label) }}</span>
                                </a>
                            @endforeach
                        @endif
                    </div>

                    <div class="mt-auto space-y-1 border-t border-border-subtle pt-3">
                        @php $settingsActive = request()->routeIs(['workspace.settings', 'settings.reminders', 'settings.invoices*', 'settings.plan*', 'settings.data', 'profile.edit', 'security.edit', 'appearance.edit']); @endphp
                        <a
                            href="{{ route('workspace.settings') }}"
                            wire:navigate
                            @if ($settingsActive) aria-current="page" @endif
                            @class([
                                'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                'bg-surface-subtle font-semibold text-ink' => $settingsActive,
                                'text-ink-muted hover:bg-surface-subtle hover:text-ink' => ! $settingsActive,
                            ])
                        >
                            <x-ui.icon name="gear" class="mr-3 w-4 text-center" />
                            <span>{{ __('Settings') }}</span>
                        </a>
                        @php
                            $feedbackActive = request()->routeIs('feedback.*');
                        @endphp
                        <a
                            href="{{ route('feedback.index') }}"
                            wire:navigate
                            @if ($feedbackActive) aria-current="page" @endif
                            @class([
                                'flex min-h-11 items-center rounded-xl px-3 py-2 text-sm font-medium transition-colors duration-150',
                                'bg-surface-subtle font-semibold text-ink' => $feedbackActive,
                                'text-ink-muted hover:bg-surface-subtle hover:text-ink' => ! $feedbackActive,
                            ])
                        >
                            <x-ui.icon name="inbox" class="mr-3 w-4 text-center" />
                            <span>{{ __('Feedback') }}</span>
                        </a>
                    </div>
                </nav>

                <div class="flex h-16 shrink-0 items-center border-t border-border-subtle px-3.5">
                    <div class="flex w-full items-center justify-between gap-2.5 rounded-xl px-2 py-1">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-surface-subtle text-xs font-semibold text-ink">
                                {{ auth()->user()->initials() }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-ink">{{ auth()->user()->name }}</p>
                                <p class="truncate text-xs text-ink-muted">{{ auth()->user()->email }}</p>
                            </div>
                        </div>
                        <form x-ref="desktopLogoutForm" method="POST" action="{{ route('logout') }}" class="shrink-0">
                            @csrf
                            <button
                                type="button"
                                x-on:click="$dispatch('confirm-action', {
                                    title: @js(__('Log out?')),
                                    message: @js(__('You will need to sign in again to access your workspace.')),
                                    confirmLabel: @js(__('Log out')),
                                    variant: 'danger',
                                    onConfirm: () => $refs.desktopLogoutForm.submit(),
                                })"
                                title="{{ __('Log out') }}"
                                aria-label="{{ __('Log out') }}"
                                class="flex size-9 items-center justify-center rounded-lg text-ink-muted transition-colors duration-150 hover:bg-surface-subtle hover:text-ink"
                            >
                                <x-ui.icon name="right-from-bracket" />
                            </button>
                        </form>
                    </div>
                </div>
            </aside>

            <main class="flex min-h-dvh min-w-0 flex-1 flex-col pb-24 lg:pb-0">
                {{-- Mobile Top Bar (< lg) --}}
                <header class="sticky top-0 z-30 border-b border-border-subtle bg-surface/95 pt-[env(safe-area-inset-top)] backdrop-blur lg:hidden">
                    <div class="flex h-14 items-center justify-between gap-3 px-4">
                        <div class="flex min-w-0 items-center gap-2.5">
                            @if ($backRoute)
                                <a href="{{ $backRoute }}" wire:navigate aria-label="{{ __('Back') }}" class="flex size-10 -ml-2 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-subtle hover:text-ink">
                                    <x-ui.icon name="arrow-left" />
                                </a>
                            @elseif ($isHome && $sidebarWorkspace?->logoUrl())
                                <img src="{{ $sidebarWorkspace->logoUrl() }}" alt="{{ $sidebarWorkspace->name }}" class="h-7 max-w-20 shrink-0 rounded object-contain" />
                            @endif
                            <span class="truncate text-base font-semibold text-ink">{{ $mobileTitle }}</span>
                        </div>
                    </div>
                </header>

                <div class="flex-1">
                    {{ $slot }}
                </div>

                <footer class="sticky bottom-[calc(4rem+env(safe-area-inset-bottom))] z-20 border-t border-border-subtle bg-canvas/95 backdrop-blur lg:bottom-0">
                    <div class="mx-auto flex min-h-16 w-full max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 text-xs text-ink-muted sm:px-6 lg:h-16 lg:px-8 lg:py-0">
                        <span>{{ \App\Support\HubVersion::full() }}</span>
                        <div class="flex items-center gap-4">
                            <a href="{{ route('about') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('About Hub') }}</a>
                            <a href="{{ route('terms') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Terms') }}</a>
                            <a href="{{ route('privacy') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Privacy') }}</a>
                        </div>
                    </div>
                </footer>
            </main>

            {{-- Mobile Bottom Tab Bar (< lg) --}}
            <nav
                aria-label="{{ __('Mobile navigation') }}"
                class="fixed inset-x-0 bottom-0 z-40 border-t border-border-subtle bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
            >
                <div class="mx-auto grid h-16 max-w-md grid-cols-5 items-center px-1">
                    <a
                        href="{{ route('dashboard') }}"
                        wire:navigate
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif
                        @class([
                            'flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-accent' => request()->routeIs('dashboard'),
                            'text-ink-muted hover:text-ink' => ! request()->routeIs('dashboard'),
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
                            'text-accent' => request()->routeIs('purchases.*'),
                            'text-ink-muted hover:text-ink' => ! request()->routeIs('purchases.*'),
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
                            class="-mt-5 flex size-13 items-center justify-center rounded-full bg-accent text-accent-foreground shadow-lg transition-transform active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2"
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
                            'text-accent' => request()->routeIs('clients.*'),
                            'text-ink-muted hover:text-ink' => ! request()->routeIs('clients.*'),
                        ])
                    >
                        <x-ui.icon name="users" class="text-base" />
                        <span>{{ __('Clients') }}</span>
                    </a>

                    <button
                        type="button"
                        x-ref="moreTrigger"
                        x-on:click="moreOpen = true"
                        @if ($isMoreActive) aria-current="page" @endif
                        @class([
                            'relative flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl text-[11px] font-medium transition-colors',
                            'text-accent' => $isMoreActive,
                            'text-ink-muted hover:text-ink' => ! $isMoreActive,
                        ])
                    >
                        @can('admin')
                            <span data-admin-dot class="absolute top-1.5 right-4 h-2 w-2 rounded-full bg-violet-500" aria-hidden="true"></span>
                        @endcan
                        <x-ui.icon name="ellipsis" class="text-base" />
                        <span>{{ __('More') }}</span>
                    </button>
                </div>
            </nav>

            {{-- Mobile "More" Bottom Sheet --}}
            <div
                x-cloak
                x-show="moreOpen"
                x-trap.noscroll.inert="moreOpen"
                x-on:keydown.escape.window="if (moreOpen) { moreOpen = false; $nextTick(() => $refs.moreTrigger?.focus()) }"
                class="fixed inset-0 z-50 flex items-end justify-center lg:hidden"
                role="dialog"
                aria-modal="true"
                aria-label="{{ __('More options') }}"
            >
                <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close menu') }}" x-on:click="moreOpen = false; $nextTick(() => $refs.moreTrigger?.focus())"></button>
                <div class="relative z-10 w-full rounded-t-sheet border-t border-border-subtle bg-surface px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-sheet">
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700" aria-hidden="true"></div>
                    <div class="space-y-2">
                        @include('layouts.app.admin-switch', ['mobile' => true])
                        <div class="space-y-1">
                            @if ($inAdminMode && \Illuminate\Support\Facades\Gate::allows('admin'))
                                <a href="{{ route('admin.dashboard') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="shield" class="w-4 text-center" />
                                    <span>{{ __('Dashboard') }}</span>
                                </a>
                                <a href="{{ route('admin.subscribers') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="users" class="w-4 text-center" />
                                    <span>{{ __('Subscribers') }}</span>
                                </a>
                                <a href="{{ route('admin.users') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="user" class="w-4 text-center" />
                                    <span>{{ __('Users') }}</span>
                                </a>
                                <a href="{{ route('admin.payments') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="file-lines" class="w-4 text-center" />
                                    <span>{{ __('Payments') }}</span>
                                </a>
                                <a href="{{ route('admin.emails') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="envelope" class="w-4 text-center" />
                                    <span>{{ __('Emails') }}</span>
                                </a>
                                <a href="{{ route('admin.feedback') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="inbox" class="w-4 text-center" />
                                    <span>{{ __('Feedback') }}</span>
                                </a>
                                <a href="{{ route('admin.log') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-violet-800 hover:bg-violet-50 dark:text-violet-200 dark:hover:bg-violet-950/50">
                                    <x-ui.icon name="clock" class="w-4 text-center" />
                                    <span>{{ __('Admin log') }}</span>
                                </a>
                            @endif
                            <a href="{{ route('catalog.index') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-ink hover:bg-surface-subtle">
                                <x-ui.icon name="tag" class="w-4 text-center text-ink-muted" />
                                <span>{{ __('Catalog') }}</span>
                            </a>
                            <a href="{{ route('workspace.settings') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-ink hover:bg-surface-subtle">
                                <x-ui.icon name="gear" class="w-4 text-center text-ink-muted" />
                                <span>{{ __('Settings') }}</span>
                            </a>
                            <a href="{{ route('feedback.index') }}" wire:navigate x-on:click="moreOpen = false" class="flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-ink hover:bg-surface-subtle">
                                <x-ui.icon name="inbox" class="w-4 text-center text-ink-muted" />
                                <span>{{ __('Feedback') }}</span>
                            </a>
                        </div>
                        <form x-ref="mobileLogoutForm" method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button
                                type="button"
                                x-on:click="moreOpen = false; $dispatch('confirm-action', {
                                    title: @js(__('Log out?')),
                                    message: @js(__('You will need to sign in again to access your workspace.')),
                                    confirmLabel: @js(__('Log out')),
                                    variant: 'danger',
                                    onConfirm: () => $refs.mobileLogoutForm.submit(),
                                })"
                                class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30"
                            >
                                <x-ui.icon name="right-from-bracket" class="w-4 text-center" />
                                <span>{{ __('Log out') }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        @if ($sidebarWorkspace)
            <livewire:pages::purchases.create-form :listen-to-shell="true" />
            <livewire:pages::feedback.submit-sheet />
        @endif
        <x-ui.confirm-modal />
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
