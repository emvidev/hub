<a href="{{ $attributes->get('href', route('dashboard')) }}" {{ $attributes->except('href')->class(['inline-flex min-w-0 items-center gap-2.5']) }}>
    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm shadow-indigo-950/20 dark:bg-indigo-500">
        <x-app-logo-icon class="size-5" />
    </span>
    <span class="flex min-w-0 items-baseline gap-1.5 leading-none">
        <span class="truncate text-lg font-bold tracking-tight text-zinc-950 dark:text-white">Hub</span>
        <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">by EMVI</span>
    </span>
</a>
