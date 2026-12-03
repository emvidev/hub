@props([
    'title' => null,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => $title])
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <div class="mx-auto flex min-h-dvh w-full max-w-3xl flex-col gap-8 px-4 py-8 sm:px-6 sm:py-10 lg:py-14">
            <header class="flex items-center justify-between gap-4 border-b border-border-subtle pb-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 text-base font-semibold text-ink">
                    <x-app-logo-icon class="size-7 text-ink" />
                    <span>{{ config('app.name', 'Hub') }}</span>
                </a>
                <div class="flex items-center gap-3 text-sm">
                    @auth
                        <x-ui.button size="sm" variant="primary" :href="route('dashboard')">{{ __('Dashboard') }}</x-ui.button>
                    @else
                        <a href="{{ route('login') }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">{{ __('Log in') }}</a>
                        @if (Route::has('register'))
                            <x-ui.button size="sm" variant="primary" :href="route('register')">{{ __('Get started') }}</x-ui.button>
                        @endif
                    @endauth
                </div>
            </header>

            <main class="flex-1 space-y-6">
                {{ $slot }}
            </main>

            <footer class="flex flex-wrap items-center justify-between gap-4 border-t border-border-subtle pt-6 text-xs text-ink-muted">
                <span>{{ \App\Support\HubVersion::publicLabel() }}</span>
                <div class="flex items-center gap-4">
                    <a href="{{ route('about') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('About Hub') }}</a>
                    <a href="{{ route('terms') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Terms') }}</a>
                    <a href="{{ route('privacy') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Privacy') }}</a>
                </div>
            </footer>
        </div>
    </body>
</html>
