@extends('layouts.app')

@section('title', 'Plans')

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
                        <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">Plans</h1>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">Manage your pricing plans</p>
                    </div>
                </div>

                <x-flash-message />

                <!-- Plan List Component -->
                <livewire:plans.plan-list lazy />
            </div>
        </div>
        <!-- End Content -->
    </div>
    <!-- ========== END MAIN CONTENT ========== -->
@endsection
