@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @include('partials.header')

    <!-- ========== MAIN CONTENT ========== -->
    <div class="-mt-px">
        @include('partials.sidebar')

        <!-- Content -->
        <div class="w-full lg:ps-64">
            <div class="p-4 sm:p-6 space-y-4 sm:space-y-6">
                <!-- Page Header -->
                <div class="flex justify-between items-center">
                    <div>
                        <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">Dashboard</h1>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">Welcome back, {{ auth()->user()->name }}!</p>
                    </div>
                </div>

                <!-- Stats Cards - Lazy Loaded Livewire Component -->
                <livewire:dashboard.stats lazy />

                <!-- Recent Activity - Lazy Loaded Livewire Component -->
                <livewire:dashboard.recent-activity lazy />
            </div>
        </div>
        <!-- End Content -->
    </div>
    <!-- ========== END MAIN CONTENT ========== -->
@endsection
