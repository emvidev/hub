<div>
    <!-- Recent Activity Card -->
    <div class="flex flex-col">
        <div class="-m-1.5 overflow-x-auto">
            <div class="p-1.5 min-w-full inline-block align-middle">
                <div
                    class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
                    <!-- Header -->
                    <div
                        class="px-6 py-4 grid gap-3 md:flex md:justify-between md:items-center border-b border-zinc-200 dark:border-zinc-800">
                        <div>
                            <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                                Recent Activity
                            </h2>
                        </div>
                    </div>
                    <!-- End Header -->

                    <!-- Table -->
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                        <thead class="bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                                    User</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                                    Action</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                                    Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                            @foreach ($activities as $activity)
                                <tr>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-800 dark:text-zinc-200">
                                        {{ $activity['user'] }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-800 dark:text-zinc-200">
                                        {{ $activity['action'] }}</td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-end text-sm text-zinc-500 dark:text-zinc-500">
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

</table>
<!-- End Table -->
</div>
</div>
</div>
</div>
</div>

<div wire:loading class="text-center py-8">
    <div class="animate-spin inline-block size-6 border-[3px] border-current border-t-transparent text-primary-500 rounded-full dark:text-primary-400"
        role="status" aria-label="loading">
        <span class="sr-only">Loading...</span>
    </div>
</div>
