@extends('layouts.app')

@section('title', $client->name)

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
                        <div class="flex items-center gap-x-3">
                            <a href="{{ route('clients.index') }}"
                                class="text-zinc-600 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200">
                                <i class="fa-thin fa-arrow-left"></i>
                            </a>
                            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ $client->name }}</h1>
                        </div>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400 mt-1">Client details and related information
                        </p>
                    </div>
                    <div class="flex gap-x-2">
                        <a href="{{ route('clients.edit', $client) }}"
                            class="py-2 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                            <i class="fa-thin fa-pencil"></i>
                        </a>
                    </div>
                </div>

                <x-flash-message />

                <!-- Client Detail Component -->
                <livewire:clients.client-detail :client="$client" />
            </div>
        </div>
        <!-- End Content -->
    </div>
    <!-- ========== END MAIN CONTENT ========== -->
@endsection
