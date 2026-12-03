@props([
    'variant' => 'full',
])

@php
    $freeClients = config('plans.free.clients');
@endphp

@if ($variant === 'compact')
    <div x-data="{ open: false }" class="rounded-xl border border-border-subtle bg-surface-subtle text-left">
        <button
            type="button"
            x-on:click="open = ! open"
            x-bind:aria-expanded="open.toString()"
            class="flex min-h-11 w-full items-center justify-between gap-3 px-4 py-2.5 text-sm font-medium text-ink"
        >
            <span>{{ __('New here? What is Hub →') }}</span>
            <x-ui.icon name="chevron-down" class="text-xs text-ink-muted transition-transform duration-150" ::class="open ? 'rotate-180' : ''" />
        </button>

        <div x-show="open" x-collapse x-cloak class="border-t border-border-subtle px-4 pt-3 pb-4">
            <h2 class="text-sm font-semibold tracking-tight text-ink">
                {{ __('Know who owes you what, and when.') }}
            </h2>
            <p class="mt-1.5 text-xs leading-relaxed text-ink-muted">
                {{ __("Hub isn't an invoicing app. Keep invoicing the way you do today. Hub tracks every payment, tells you when it's time to send an invoice, and reminds your clients when one is due.") }}
            </p>
            <ul class="mt-3 space-y-1.5 text-xs text-ink">
                <li class="flex items-start gap-2">
                    <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-ink-muted" />
                    <span>{{ __('Your clients, and what they bought: one-off jobs or monthly retainers.') }}</span>
                </li>
                <li class="flex items-start gap-2">
                    <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-ink-muted" />
                    <span>{{ __("See what's due and overdue, plus a short email every morning.") }}</span>
                </li>
                <li class="flex items-start gap-2">
                    <x-ui.icon name="check" class="mt-0.5 w-3.5 shrink-0 text-ink-muted" />
                    <span>{{ __('Optional, polite payment reminders to your clients.') }}</span>
                </li>
            </ul>
            <p class="mt-3 text-xs">
                <a href="{{ route('about') }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">{{ __('Learn more about Hub') }}</a>
            </p>
        </div>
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
