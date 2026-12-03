@props([
    'variant' => 'full',
])

@php
    $freeClients = config('plans.free.clients');
@endphp

@if ($variant === 'compact')
    <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-left dark:border-zinc-800 dark:bg-zinc-900/70">
        <h2 class="text-base font-semibold tracking-tight text-zinc-950 dark:text-white">
            {{ __('Know who owes you what, and when.') }}
        </h2>
        <p class="mt-1.5 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300">
            {{ __("Hub isn't an invoicing app. Keep invoicing the way you do today. Hub tracks every payment, tells you when it's time to send an invoice, and reminds your clients when one is due.") }}
        </p>
        <ul class="mt-3 space-y-1.5 text-xs text-zinc-700 dark:text-zinc-300">
            <li class="flex items-start gap-2">
                <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-indigo-600 dark:text-indigo-400" />
                <span>{{ __('Your clients, and what they bought: one-off jobs or monthly retainers.') }}</span>
            </li>
            <li class="flex items-start gap-2">
                <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-indigo-600 dark:text-indigo-400" />
                <span>{{ __("See what's due and overdue, plus a short email every morning.") }}</span>
            </li>
            <li class="flex items-start gap-2">
                <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-indigo-600 dark:text-indigo-400" />
                <span>{{ __('Optional, polite payment reminders to your clients.') }}</span>
            </li>
        </ul>
        <p class="mt-3 text-xs">
            <a href="{{ route('about') }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">{{ __('Learn more about Hub') }}</a>
        </p>
    </div>
@else
    <div class="space-y-6">
        <div class="space-y-3">
            <h2 class="text-2xl font-semibold tracking-tight text-white">
                {{ __('Know who owes you what, and when.') }}
            </h2>
            <p class="text-sm leading-relaxed text-zinc-300">
                {{ __("Hub isn't an invoicing app. Keep invoicing the way you do today. Hub tracks every payment, tells you when it's time to send an invoice, and reminds your clients when one is due.") }}
            </p>
        </div>

        <ul class="space-y-3 text-sm text-zinc-200">
            <li class="flex items-start gap-3">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-indigo-500/20 text-indigo-300">
                    <x-ui.icon name="check" class="w-3" />
                </span>
                <span>{{ __('Your clients, and what they bought: one-off jobs or monthly retainers.') }}</span>
            </li>
            <li class="flex items-start gap-3">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-indigo-500/20 text-indigo-300">
                    <x-ui.icon name="check" class="w-3" />
                </span>
                <span>{{ __("See what's due and overdue, plus a short email every morning.") }}</span>
            </li>
            <li class="flex items-start gap-3">
                <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-indigo-500/20 text-indigo-300">
                    <x-ui.icon name="check" class="w-3" />
                </span>
                <span>{{ __('Optional, polite payment reminders to your clients.') }}</span>
            </li>
        </ul>

        <p class="text-sm font-medium text-zinc-400">
            {{ __('Free for up to :count clients.', ['count' => $freeClients]) }}
            <a href="{{ route('about') }}" class="ml-1 text-white underline decoration-zinc-600 underline-offset-4 hover:decoration-white">{{ __('Learn more about Hub') }}</a>
        </p>
    </div>
@endif
