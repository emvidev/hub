<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-ink antialiased">
        <div class="relative grid min-h-dvh flex-col items-center justify-center px-4 py-8 sm:px-6 lg:max-w-none lg:grid-cols-2 lg:px-0 lg:py-0">
            <div class="relative hidden h-full flex-col justify-between bg-zinc-950 p-10 text-zinc-50 lg:flex dark:border-e dark:border-border-subtle">
                <div class="absolute inset-0 bg-zinc-950"></div>
                <a href="{{ route('home') }}" class="relative z-20 flex items-center text-lg font-medium text-white" wire:navigate>
                    <span class="flex h-10 w-10 items-center justify-center rounded-md">
                        <x-app-logo-icon class="me-2 h-7 fill-current text-white" />
                    </span>
                    {{ config('app.name', 'Hub') }}
                </a>

                <div class="relative z-20 my-auto max-w-md">
                    <x-auth.about-hub variant="full" />
                </div>

                <div class="relative z-20 flex flex-wrap items-center justify-between gap-4 text-xs text-zinc-400">
                    <span>{{ \App\Support\HubVersion::publicLabel() }}</span>
                    <div class="flex items-center gap-4">
                        <a href="{{ route('about') }}" class="underline decoration-zinc-700 underline-offset-4 hover:text-white">{{ __('About Hub') }}</a>
                        <a href="{{ route('terms') }}" class="underline decoration-zinc-700 underline-offset-4 hover:text-white">{{ __('Terms') }}</a>
                        <a href="{{ route('privacy') }}" class="underline decoration-zinc-700 underline-offset-4 hover:text-white">{{ __('Privacy') }}</a>
                    </div>
                </div>
            </div>
            <div class="w-full pb-[env(safe-area-inset-bottom)] lg:p-8">
                <div class="mx-auto flex w-full max-w-[380px] flex-col justify-center space-y-5">
                    <a href="{{ route('home') }}" class="z-20 flex flex-col items-center gap-2 font-medium text-ink lg:hidden" wire:navigate>
                        <span class="flex h-9 w-9 items-center justify-center rounded-md">
                            <x-app-logo-icon class="size-9 fill-current text-ink" />
                        </span>

                        <span class="sr-only">{{ config('app.name', 'Hub') }}</span>
                    </a>

                    {{ $slot }}

                    <div class="lg:hidden">
                        <x-auth.about-hub variant="compact" />
                    </div>

                    <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-border-subtle pt-4 text-xs text-ink-muted lg:hidden">
                        <span>{{ \App\Support\HubVersion::publicLabel() }}</span>
                        <div class="flex items-center gap-3">
                            <a href="{{ route('about') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('About Hub') }}</a>
                            <a href="{{ route('terms') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Terms') }}</a>
                            <a href="{{ route('privacy') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Privacy') }}</a>
                        </div>
                    </footer>
                </div>
            </div>
        </div>
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
