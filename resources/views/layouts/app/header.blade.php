<header class="flex h-16 items-center justify-between border-b border-zinc-200 px-6 dark:border-zinc-800">
    <h1 class="text-lg font-semibold text-zinc-950 dark:text-white">{{ $title ?? config('app.name', 'Hub') }}</h1>
    <a href="{{ route('profile.edit') }}" wire:navigate class="text-sm text-zinc-600 hover:text-zinc-950 dark:text-zinc-300 dark:hover:text-white">{{ auth()->user()->name }}</a>
</header>
