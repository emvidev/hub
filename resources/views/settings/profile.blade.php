@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    @include('partials.header')

    <!-- ========== MAIN CONTENT ========== -->
    <div class="-mt-px">
        @include('partials.sidebar')

        <!-- Content -->
        <div class="w-full lg:ps-64">
            <div class="p-4 sm:p-6 space-y-4 sm:space-y-6">
                <div class="max-w-7xl mx-auto" x-data="{ tab: 'profile' }">
                    <!-- Page Header -->
                    <div class="mb-6">
                        <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">Settings</h1>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Manage your profile and account settings</p>
                    </div>

                    <!-- Tabs -->
                    <div class="border-b border-zinc-200 dark:border-zinc-700 mb-6">
                        <nav class="flex gap-x-2">
                            <button @click="tab = 'profile'" type="button"
                                :class="tab === 'profile' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                                class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                                Profile
                            </button>
                            <button @click="tab = 'password'" type="button"
                                :class="tab === 'password' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                                class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                                Password
                            </button>
                            <button @click="tab = 'two-factor'" type="button"
                                :class="tab === 'two-factor' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                                class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                                Two-Factor
                            </button>
                            <button @click="tab = 'appearance'" type="button"
                                :class="tab === 'appearance' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                                    'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                                class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                                Appearance
                            </button>
                        </nav>
                    </div>

                    <!-- Content -->
                    <div class="max-w-4xl">
                        <div x-show="tab === 'profile'">
                            <livewire:settings.profile-form />
                        </div>
                        <div x-show="tab === 'password'" style="display: none;">
                            <livewire:settings.password-form />
                        </div>
                        <div x-show="tab === 'two-factor'" style="display: none;">
                            <livewire:settings.two-factor-form />
                        </div>
                        <div x-show="tab === 'appearance'" style="display: none;">
                            <livewire:settings.appearance-form />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- ========== END MAIN CONTENT ========== -->
@endsection
