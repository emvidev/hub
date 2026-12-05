@props([
    'mobile' => false,
])

@php
    $authUser = auth()->user();
    $isAppOwner = $authUser instanceof \App\Models\User && $authUser->isAppOwner();
    $canAdmin = \Illuminate\Support\Facades\Gate::allows('admin');
@endphp

@if ($isAppOwner || $canAdmin)
    <div class="rounded-xl border border-violet-200 bg-violet-50/70 p-2 dark:border-violet-800 dark:bg-violet-950/40">
        <div class="flex items-center justify-between gap-2 px-2 py-1">
            <div class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-violet-700 dark:text-violet-300">
                <x-ui.icon name="shield" class="w-3.5 text-center" />
                <span>{{ __('Admin') }}</span>
            </div>
            <span class="rounded-full bg-violet-100 px-2 py-0.5 text-[10px] font-semibold text-violet-700 dark:bg-violet-900/70 dark:text-violet-200">
                {{ __('App owner') }}
            </span>
        </div>

        @if ($canAdmin)
            <div class="mt-1 space-y-1">
                @php $adminDashboardActive = request()->routeIs('admin.dashboard'); @endphp
                <a
                    href="{{ route('admin.dashboard') }}"
                    wire:navigate
                    @if ($mobile) x-on:click="moreOpen = false" @endif
                    @if ($adminDashboardActive) aria-current="page" @endif
                    @class([
                        'flex items-center rounded-lg px-2.5 py-2 text-sm font-medium transition-colors duration-150',
                        'min-h-11' => ! $mobile,
                        'min-h-12' => $mobile,
                        'bg-violet-100/90 font-semibold text-violet-950 dark:bg-violet-900/60 dark:text-violet-100' => $adminDashboardActive,
                        'text-violet-900/80 hover:bg-violet-100/60 hover:text-violet-950 dark:text-violet-200/90 dark:hover:bg-violet-900/40 dark:hover:text-violet-100' => ! $adminDashboardActive,
                    ])
                >
                    <x-ui.icon name="shield" class="mr-3 w-4 text-center" />
                    <span>{{ __('Dashboard') }}</span>
                </a>

                @php $adminFeedbackActive = request()->routeIs('admin.feedback'); @endphp
                <a
                    href="{{ route('admin.feedback') }}"
                    wire:navigate
                    @if ($mobile) x-on:click="moreOpen = false" @endif
                    @if ($adminFeedbackActive) aria-current="page" @endif
                    @class([
                        'flex items-center rounded-lg px-2.5 py-2 text-sm font-medium transition-colors duration-150',
                        'min-h-11' => ! $mobile,
                        'min-h-12' => $mobile,
                        'bg-violet-100/90 font-semibold text-violet-950 dark:bg-violet-900/60 dark:text-violet-100' => $adminFeedbackActive,
                        'text-violet-900/80 hover:bg-violet-100/60 hover:text-violet-950 dark:text-violet-200/90 dark:hover:bg-violet-900/40 dark:hover:text-violet-100' => ! $adminFeedbackActive,
                    ])
                >
                    <x-ui.icon name="inbox" class="mr-3 w-4 text-center" />
                    <span>{{ __('Feedback') }}</span>
                </a>
            </div>
        @else
            <div class="mt-1">
                <a
                    href="{{ route('security.edit') }}"
                    wire:navigate
                    @if ($mobile) x-on:click="moreOpen = false" @endif
                    class="flex min-h-11 items-center gap-2.5 rounded-lg px-2.5 py-2 text-xs font-medium text-violet-800 hover:bg-violet-100/60 dark:text-violet-200 dark:hover:bg-violet-900/40"
                >
                    <x-ui.icon name="lock" class="w-3.5 shrink-0 text-center" />
                    <span>{{ __('Turn on two-factor login to open Admin') }}</span>
                </a>
            </div>
        @endif
    </div>
@endif
