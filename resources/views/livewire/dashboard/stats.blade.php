<div>
    <!-- Stats Grid -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 mb-6">
        @foreach ($stats as $stat)
            <div class="flex flex-col bg-white border shadow-sm rounded-xl dark:bg-zinc-900 dark:border-zinc-800">
                <div class="p-4 md:p-5">
                    <div class="flex items-center gap-x-2">
                        <p class="text-xs uppercase tracking-wide text-zinc-500 dark:text-zinc-500">
                            {{ $stat['title'] }}
                        </p>
                    </div>

                    <div class="mt-1 flex items-center gap-x-2">
                        <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $stat['value'] }}
                        </h3>
                        <span
                            class="inline-flex items-center gap-x-1 py-0.5 px-2 rounded-full bg-teal-100 text-teal-800 text-xs font-medium dark:bg-teal-500/10 dark:text-teal-500">
                            <svg class="inline-block size-4 self-center" xmlns="http://www.w3.org/2000/svg" width="24"
                                height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="22 7 13.5 15.5 8.5 10.5 2 17" />
                                <polyline points="16 7 22 7 22 13" />
                            </svg>
                            {{ $stat['change'] }}
                        </span>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
