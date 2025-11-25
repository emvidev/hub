<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }} - @yield('title', 'Login')</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="bg-zinc-50 dark:bg-zinc-900 antialiased">
    <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0">
        <!-- Logo -->
        <div class="mb-6">
            <a href="/" class="flex items-center gap-2 text-2xl font-semibold text-zinc-900 dark:text-white">
                <svg class="w-8 h-8" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd"
                        d="M10 2a8 8 0 100 16 8 8 0 000-16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z"
                        clip-rule="evenodd" />
                </svg>
                {{ config('app.name', 'Laravel') }}
            </a>
        </div>

        <!-- Dark Mode Toggle -->
        <div class="mb-6">
            <button onclick="toggleDarkMode()" type="button"
                class="hs-dark-mode hs-dark-mode-active:hidden inline-flex items-center gap-x-2 py-2 px-3 bg-white border border-zinc-200 text-sm text-zinc-800 rounded-lg hover:bg-zinc-50 focus:outline-none focus:bg-zinc-50 dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:focus:bg-zinc-700">
                <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
                </svg>
                Dark
            </button>
            <button onclick="toggleDarkMode()" type="button"
                class="hs-dark-mode hs-dark-mode-active:inline-flex hidden items-center gap-x-2 py-2 px-3 bg-white border border-zinc-200 text-sm text-zinc-800 rounded-lg hover:bg-zinc-50 focus:outline-none focus:bg-zinc-50 dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-700 dark:focus:bg-zinc-700">
                <svg class="shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <circle cx="12" cy="12" r="4"></circle>
                    <path d="M12 2v2"></path>
                    <path d="M12 20v2"></path>
                    <path d="m4.93 4.93 1.41 1.41"></path>
                    <path d="m17.66 17.66 1.41 1.41"></path>
                    <path d="M2 12h2"></path>
                    <path d="M20 12h2"></path>
                    <path d="m6.34 17.66-1.41 1.41"></path>
                    <path d="m19.07 4.93-1.41 1.41"></path>
                </svg>
                Light
            </button>
        </div>

        <!-- Card -->
        <div class="w-full sm:max-w-md px-6 py-8 bg-white dark:bg-zinc-800 shadow-md overflow-hidden sm:rounded-lg">
            @yield('content')
        </div>

        <!-- Footer -->
        <div class="mt-6 text-center text-sm text-zinc-600 dark:text-zinc-400">
            &copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.
        </div>
    </div>

    @livewireScripts

    <script>
        // Initialize dark mode based on system preference or saved preference
        (function() {
            const savedMode = getCookie('dark-mode');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

            if (savedMode === 'dark' || (!savedMode && prefersDark)) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }

            // Listen for system preference changes
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
                if (!getCookie('dark-mode')) {
                    if (e.matches) {
                        document.documentElement.classList.add('dark');
                    } else {
                        document.documentElement.classList.remove('dark');
                    }
                }
            });
        })();

        function getCookie(name) {
            const value = `; ${document.cookie}`;
            const parts = value.split(`; ${name}=`);
            if (parts.length === 2) return parts.pop().split(';').shift();
        }

        // Dark mode toggle functionality
        function toggleDarkMode() {
            const html = document.documentElement;
            const isDark = html.classList.contains('dark');
            const lightButtons = document.querySelectorAll('.hs-dark-mode:not(.hs-dark-mode-active\\:hidden)');
            const darkButtons = document.querySelectorAll('.hs-dark-mode.hs-dark-mode-active\\:hidden');

            if (isDark) {
                html.classList.remove('dark');
                document.cookie = 'dark-mode=light; path=/; max-age=31536000';
                lightButtons.forEach(btn => btn.classList.remove('hidden'));
                darkButtons.forEach(btn => btn.classList.add('hidden'));
            } else {
                html.classList.add('dark');
                document.cookie = 'dark-mode=dark; path=/; max-age=31536000';
                lightButtons.forEach(btn => btn.classList.add('hidden'));
                darkButtons.forEach(btn => btn.classList.remove('hidden'));
            }
        }

        // Initialize dark mode button visibility
        document.addEventListener('DOMContentLoaded', function() {
            const isDark = document.documentElement.classList.contains('dark');
            const lightButtons = document.querySelectorAll('.hs-dark-mode:not(.hs-dark-mode-active\\:hidden)');
            const darkButtons = document.querySelectorAll('.hs-dark-mode.hs-dark-mode-active\\:hidden');

            if (isDark) {
                lightButtons.forEach(btn => btn.classList.add('hidden'));
                darkButtons.forEach(btn => btn.classList.remove('hidden'));
            } else {
                lightButtons.forEach(btn => btn.classList.remove('hidden'));
                darkButtons.forEach(btn => btn.classList.add('hidden'));
            }
        });
    </script>
</body>

</html>
