<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="relative grid min-h-dvh flex-col items-center justify-center px-4 py-8 sm:px-6 lg:max-w-none lg:grid-cols-2 lg:px-0 lg:py-0">
            <div class="relative hidden h-full flex-col justify-between bg-zinc-900 p-10 text-white lg:flex dark:border-e dark:border-neutral-800">
                <div class="absolute inset-0 bg-neutral-900"></div>
                <a href="{{ route('home') }}" class="relative z-20 flex items-center text-lg font-medium" wire:navigate>
                    <span class="flex h-10 w-10 items-center justify-center rounded-md">
                        <x-app-logo-icon class="me-2 h-7 fill-current text-white" />
                    </span>
                    {{ config('app.name', 'Laravel') }}
                </a>

                <div class="relative z-20 my-auto max-w-md">
                    <x-auth.about-hub variant="full" />
                </div>

                <div class="relative z-20 text-xs text-zinc-500">
                    {{ config('app.name', 'Hub') }}
                </div>
            </div>
            <div class="w-full lg:p-8">
                <div class="mx-auto flex w-full max-w-[380px] flex-col justify-center space-y-6">
                    <a href="{{ route('home') }}" class="z-20 flex flex-col items-center gap-2 font-medium lg:hidden" wire:navigate>
                        <span class="flex h-9 w-9 items-center justify-center rounded-md">
                            <x-app-logo-icon class="size-9 fill-current text-black dark:text-white" />
                        </span>

                        <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                    </a>

                    <div class="lg:hidden">
                        <x-auth.about-hub variant="compact" />
                    </div>

                    {{ $slot }}
                </div>
            </div>
        </div>
        <x-ui.toast />
        @livewireScripts
    </body>
</html>
