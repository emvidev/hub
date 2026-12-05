@props([
    'mobile' => false,
])

@php
    $authUser = auth()->user();
    $isAppOwner = $authUser instanceof \App\Models\User && $authUser->isAppOwner();
    $canAdmin = \Illuminate\Support\Facades\Gate::allows('admin');
    $inAdminMode = request()->routeIs('admin.*');
@endphp

@if ($isAppOwner || $canAdmin)
    <div x-data="{ open2faHint: false }" class="relative">
        <div class="grid grid-cols-2 gap-1 rounded-xl border border-border-subtle bg-surface-subtle p-1" role="group" aria-label="{{ __('Workspace or Admin mode') }}">
            <a
                href="{{ route('dashboard') }}"
                wire:navigate
                @if ($mobile) x-on:click="moreOpen = false" @endif
                @if (! $inAdminMode) aria-current="true" @endif
                @class([
                    'flex items-center justify-center rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all',
                    'bg-surface text-ink shadow-xs dark:bg-surface-elevated' => ! $inAdminMode,
                    'text-ink-muted hover:text-ink' => $inAdminMode,
                ])
            >
                {{ __('Workspace') }}
            </a>

            @if ($canAdmin)
                <a
                    href="{{ route('admin.dashboard') }}"
                    wire:navigate
                    @if ($mobile) x-on:click="moreOpen = false" @endif
                    @if ($inAdminMode) aria-current="true" @endif
                    @class([
                        'flex items-center justify-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-all',
                        'bg-surface text-violet-700 shadow-xs dark:bg-surface-elevated dark:text-violet-300' => $inAdminMode,
                        'text-violet-700/80 hover:text-violet-800 dark:text-violet-300/80 dark:hover:text-violet-200' => ! $inAdminMode,
                    ])
                >
                    <x-ui.icon name="shield" class="w-3.5 text-center" />
                    <span>{{ __('Admin') }}</span>
                </a>
            @else
                <button
                    type="button"
                    data-admin-dimmed
                    x-on:click="open2faHint = ! open2faHint"
                    class="flex items-center justify-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-violet-700/50 transition-opacity hover:text-violet-700/75 dark:text-violet-300/50 dark:hover:text-violet-300/75"
                >
                    <x-ui.icon name="shield" class="w-3.5 text-center" />
                    <span>{{ __('Admin') }}</span>
                </button>
            @endif
        </div>

        @if (! $canAdmin)
            <div
                x-cloak
                x-show="open2faHint"
                x-on:click.outside="open2faHint = false"
                class="mt-2 rounded-xl border border-violet-200 bg-violet-50/90 p-3 text-xs text-violet-900 shadow-sm dark:border-violet-800 dark:bg-violet-950/90 dark:text-violet-100"
            >
                <p class="font-medium">{{ __('Turn on two-factor login to open Admin') }}</p>
                <a
                    href="{{ route('security.edit') }}"
                    wire:navigate
                    @if ($mobile) x-on:click="moreOpen = false" @endif
                    class="mt-1.5 inline-flex items-center gap-1 font-semibold text-violet-700 underline hover:text-violet-900 dark:text-violet-300 dark:hover:text-violet-100"
                >
                    {{ __('Settings → Security') }}
                </a>
            </div>
        @endif
    </div>
@endif
