<?php

use Livewire\Volt\Component;
use Livewire\Attributes\Lazy;

new class extends Component {
    public array $activities = [];

    public function mount(): void
    {
        // Simulate loading data
        sleep(1);

        $this->activities = [['user' => 'John Doe', 'action' => 'Created a new project', 'time' => '2 minutes ago'], ['user' => 'Jane Smith', 'action' => 'Updated user settings', 'time' => '1 hour ago'], ['user' => 'Bob Johnson', 'action' => 'Uploaded 5 files', 'time' => '3 hours ago'], ['user' => 'Alice Williams', 'action' => 'Completed a task', 'time' => '5 hours ago']];
    }
}; ?>

<div>
    <div class="flex flex-col">
        <div class="-m-1.5 overflow-x-auto">
            <div class="p-1.5 min-w-full inline-block align-middle">
                <div
                    class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-800 dark:border-zinc-700">
                    <!-- Header -->
                    <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-700">
                        <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                            Recent Activity
                        </h2>
                    </div>
                    <!-- End Header -->

                    <!-- Table -->
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                        <thead class="bg-zinc-50 dark:bg-zinc-700">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-400">
                                    User</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-400">
                                    Action</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase dark:text-zinc-400">
                                    Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($activities as $activity)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-700">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                        {{ $activity['user'] }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-800 dark:text-zinc-200">
                                        {{ $activity['action'] }}</td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-end text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $activity['time'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <!-- End Table -->
                </div>
            </div>
        </div>
    </div>
</div>

<div wire:loading class="text-center py-8">
    <div class="animate-spin inline-block size-6 border-[3px] border-current border-t-transparent text-blue-600 rounded-full dark:text-blue-500"
        role="status" aria-label="loading">
        <span class="sr-only">Loading...</span>
    </div>
</div>
