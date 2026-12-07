<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 bg-zinc-100 p-6 md:p-10 dark:bg-zinc-950">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <span class="flex h-9 w-9 mb-1 items-center justify-center rounded-md">
                        <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                    </span>
                    <span class="sr-only">{{ config('app.name', 'Hub') }}</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>

                <footer class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-border-subtle pt-4 text-xs text-ink-muted">
                    <span>{{ \App\Support\HubVersion::publicLabel() }}</span>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('about') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('About Hub') }}</a>
                        <a href="{{ route('terms') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Terms') }}</a>
                        <a href="{{ route('privacy') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Privacy') }}</a>
                    </div>
                </footer>
            </div>
        </div>
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
