<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Lazy;

new class extends Component {
    public array $stats = [];

    public function mount(): void
    {
        // Simulate loading data
        sleep(1);

        $this->stats = [['title' => 'Total Users', 'value' => '2,543', 'change' => '+12%', 'icon' => 'users'], ['title' => 'Revenue', 'value' => '$45,231', 'change' => '+23%', 'icon' => 'dollar'], ['title' => 'Orders', 'value' => '1,234', 'change' => '+8%', 'icon' => 'shopping']];
    }
}; ?>

<div>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($stats as $stat)
            <div class="flex flex-col bg-white border shadow-sm rounded-xl dark:bg-zinc-800 dark:border-zinc-700">
                <div class="p-4 md:p-5">
                    <div class="flex items-center gap-x-2">
                        <p class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                            {{ $stat['title'] }}
                        </p>
                    </div>

                    <div class="mt-1 flex items-center gap-x-2">
                        <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $stat['value'] }}
                        </h3>
                        <span
                            class="inline-flex items-center gap-x-1 py-0.5 px-2 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-500/10 dark:text-green-500">
                            {{ $stat['change'] }}
                        </span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<div wire:loading class="text-center py-8">
    <div class="animate-spin inline-block size-6 border-[3px] border-current border-t-transparent text-blue-600 rounded-full dark:text-blue-500"
        role="status" aria-label="loading">
        <span class="sr-only">Loading...</span>
    </div>
</div>
