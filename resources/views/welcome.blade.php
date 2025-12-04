<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Laravel') }}</title>

    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-zinc-50 dark:bg-zinc-900 antialiased flex flex-col min-h-screen">
    <!-- Hero Section -->
    <div class="relative overflow-hidden grow">
        <div class="max-w-[85rem] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-24">
            <!-- Navigation -->
            @if (Route::has('login'))
                <div class="absolute top-0 end-0 p-6">
                    @auth
                        <a href="{{ url('/dashboard') }}"
                            class="inline-flex items-center gap-x-2 py-2 px-3 bg-white border border-zinc-200 text-sm text-zinc-800 rounded-lg hover:bg-zinc-50 focus:outline-none focus:bg-zinc-50 dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-700 dark:focus:bg-zinc-700">
                            Dashboard
                        </a>
                    @else
                        <div class="flex items-center gap-x-3">
                            <a href="{{ route('login') }}"
                                class="inline-flex items-center gap-x-2 py-2 px-3 text-sm font-medium text-zinc-800 hover:bg-zinc-50 focus:outline-none focus:bg-zinc-50 rounded-lg dark:text-zinc-200 dark:hover:bg-zinc-800 dark:focus:bg-zinc-800">
                                Log in
                            </a>
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}"
                                    class="inline-flex items-center gap-x-2 py-2 px-3 bg-primary-500 border border-transparent text-sm font-medium text-zinc-950 rounded-lg hover:bg-primary-600 focus:outline-none focus:bg-primary-600">
                                    Register
                                </a>
                            @endif
                        </div>
                    @endauth
                </div>
            @endif

            <!-- Content -->
            <div class="max-w-2xl text-center mx-auto">
                <h1 class="block text-4xl font-bold text-zinc-800 sm:text-5xl md:text-6xl dark:text-white">
                    Welcome to <span class="text-primary-500">{{ config('app.name', 'Laravel') }}</span>
                </h1>
            </div>

            <div class="mt-5 max-w-2xl text-center mx-auto">
                <p class="text-lg text-zinc-600 dark:text-zinc-400">
                    A powerful platform built with Laravel, Livewire, and Preline UI. Get started by exploring our
                    features or creating your account.
                </p>
            </div>

            <!-- Buttons -->
            <div class="mt-8 gap-3 flex justify-center">
                @auth
                    <a href="{{ route('dashboard') }}"
                        class="inline-flex justify-center items-center gap-x-3 text-center bg-primary-500 hover:bg-primary-600 border border-transparent text-zinc-950 text-sm font-medium rounded-md focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2 focus:ring-offset-white py-3 px-4 dark:focus:ring-offset-zinc-800">
                        Go to Dashboard
                        <svg class="flex-shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </a>
                @else
                    <a href="{{ route('register') }}"
                        class="inline-flex justify-center items-center gap-x-3 text-center bg-primary-500 hover:bg-primary-600 border border-transparent text-zinc-950 text-sm font-medium rounded-md focus:outline-none focus:ring-2 focus:ring-primary-600 focus:ring-offset-2 focus:ring-offset-white py-3 px-4 dark:focus:ring-offset-zinc-800">
                        Get Started
                        <svg class="flex-shrink-0 size-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </a>
                @endauth
                <a href="https://laravel.com/docs" target="_blank"
                    class="inline-flex justify-center items-center gap-x-3 text-center bg-white hover:bg-zinc-100 border border-zinc-200 text-zinc-800 text-sm font-medium rounded-md focus:outline-none focus:ring-2 focus:ring-zinc-800 focus:ring-offset-2 focus:ring-offset-white py-3 px-4 dark:bg-zinc-800 dark:hover:bg-zinc-700 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-zinc-200 dark:focus:ring-offset-zinc-800">
                    Documentation
                </a>
            </div>
        </div>

        <!-- Features Grid -->
        <div class="max-w-[85rem] px-4 py-10 sm:px-6 lg:px-8 lg:py-14 mx-auto">
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 items-center gap-6">
                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                            <circle cx="9" cy="7" r="4" />
                            <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                            <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            User Management
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Complete authentication system with Laravel Fortify including registration, login, and password
                        reset.
                    </p>
                </div>
                <!-- End Card -->

                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            Livewire Components
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Dynamic interfaces with Livewire Volt, featuring lazy loading and reactive components.
                    </p>
                </div>
                <!-- End Card -->

                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"></path>
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            Dark Mode
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        System-preference based dark mode with manual toggle support across all pages.
                    </p>
                </div>
                <!-- End Card -->

                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <rect width="18" height="18" x="3" y="3" rx="2" />
                            <path d="M3 9h18" />
                            <path d="M9 21V9" />
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            Responsive Design
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Mobile-first design with Preline UI components and Tailwind CSS v4.
                    </p>
                </div>
                <!-- End Card -->

                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z" />
                            <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z" />
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            Database Schema
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Complete database structure with migrations for users, clients, services, and invoicing.
                    </p>
                </div>
                <!-- End Card -->

                <!-- Card -->
                <div
                    class="flex flex-col bg-white border border-zinc-200 shadow-sm rounded-xl p-4 md:p-5 dark:bg-zinc-800 dark:border-zinc-700">
                    <div class="flex items-center gap-x-2">
                        <svg class="flex-shrink-0 size-5 text-zinc-600 dark:text-zinc-400"
                            xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                            stroke-linejoin="round">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                        </svg>
                        <h3 class="font-semibold text-zinc-800 dark:text-white">
                            Modern Stack
                        </h3>
                    </div>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                        Built with Laravel 12, Livewire 3, Tailwind CSS v4, and modern development tools.
                    </p>
                </div>
                <!-- End Card -->
            </div>
        </div>
        <!-- End Features Grid -->
    </div>

    <!-- Footer -->
    <footer class="mt-auto w-full max-w-[85rem] py-10 px-4 sm:px-6 lg:px-8 mx-auto">
        <div class="text-center">
            <div>
                <a class="flex-none text-xl font-semibold text-zinc-800 dark:text-white"
                    href="/">{{ config('app.name', 'Laravel') }}</a>
            </div>

            <div class="mt-3">
                <p class="text-zinc-500 dark:text-zinc-400">&copy; {{ date('Y') }} {{ config('app.name') }}. All
                    rights reserved.</p>
            </div>
        </div>
    </footer>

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
    </script>
</body>

</html>
