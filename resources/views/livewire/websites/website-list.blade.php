<div>
    <x-flash-message />

    <!-- Stats Grid -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6">
        <div
            class="flex flex-col bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="p-4 md:p-5 flex gap-4">
                <div
                    class="shrink-0 w-20 flex justify-center items-center size-11 bg-zinc-100 rounded-lg dark:bg-zinc-800">
                    <i class="fa-thin fa-globe text-lg text-zinc-600 dark:text-zinc-400"></i>
                </div>
                <div class="grow">
                    <p class="text-xs uppercase text-zinc-500 dark:text-zinc-500">Total Websites</p>
                    <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200 mt-1">
                        {{ number_format($totalWebsites) }}
                    </h3>
                </div>
            </div>
        </div>

        <div
            class="flex flex-col bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="p-4 md:p-5 flex gap-4">
                <div
                    class="shrink-0 w-20 flex justify-center items-center size-11 bg-zinc-100 rounded-lg dark:bg-zinc-800">
                    <i class="fa-thin fa-check-circle text-lg text-zinc-600 dark:text-zinc-400"></i>
                </div>
                <div class="grow">
                    <p class="text-xs uppercase text-zinc-500 dark:text-zinc-500">Active</p>
                    <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200 mt-1">
                        {{ number_format($activeWebsites) }}
                    </h3>
                </div>
            </div>
        </div>

        <div
            class="flex flex-col bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="p-4 md:p-5 flex gap-4">
                <div
                    class="shrink-0 w-20 flex justify-center items-center size-11 bg-zinc-100 rounded-lg dark:bg-zinc-800">
                    <i class="fa-thin fa-pause-circle text-lg text-zinc-600 dark:text-zinc-400"></i>
                </div>
                <div class="grow">
                    <p class="text-xs uppercase text-zinc-500 dark:text-zinc-500">Inactive</p>
                    <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200 mt-1">
                        {{ number_format($inactiveWebsites) }}
                    </h3>
                </div>
            </div>
        </div>

        <div
            class="flex flex-col bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="p-4 md:p-5 flex gap-4">
                <div
                    class="shrink-0 w-20 flex justify-center items-center size-11 bg-zinc-100 rounded-lg dark:bg-zinc-800">
                    <i class="fa-thin fa-ban text-lg text-zinc-600 dark:text-zinc-400"></i>
                </div>
                <div class="grow">
                    <p class="text-xs uppercase text-zinc-500 dark:text-zinc-500">Suspended</p>
                    <h3 class="text-xl sm:text-2xl font-medium text-zinc-800 dark:text-zinc-200 mt-1">
                        {{ number_format($suspendedWebsites) }}
                    </h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Card -->
    <div
        class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
        <!-- Header -->
        <div class="px-6 py-4 flex justify-between items-center border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">Websites</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Manage your websites</p>
            </div>

            <div class="flex gap-x-2">
                <div class="relative">
                    <input type="text" wire:model.live.debounce.300ms="search"
                        class="py-2 px-3 ps-9 pe-3 w-64 border border-zinc-300 dark:border-zinc-600 bg-white text-sm rounded-lg dark:bg-zinc-800 dark:text-zinc-300 placeholder:text-zinc-400"
                        placeholder="Search websites...">
                    <div class="absolute inset-y-0 start-0 flex items-center pointer-events-none ps-3">
                        <i class="fa-thin fa-magnifying-glass text-zinc-400"></i>
                    </div>
                </div>

                <a href="{{ route('websites.create') }}"
                    class="py-1.5 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 whitespace-nowrap">
                    <i class="fa-thin fa-plus"></i>
                </a>
            </div>
        </div>

        <!-- Table -->
        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Domain</th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Client</th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Owner</th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Status</th>
                    <th scope="col"
                        class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($websites as $website)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/90">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $website->domain }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $website->client->name }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $website->owner->name }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                            <span @class([
                                'px-2 py-0.5 text-xs font-semibold rounded',
                                'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' =>
                                    $website->status === 'active',
                                'bg-zinc-100 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200' =>
                                    $website->status === 'inactive',
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' =>
                                    $website->status === 'pending',
                                'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' =>
                                    $website->status === 'suspended',
                            ])>
                                {{ ucfirst($website->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-end text-sm">
                            <div class="flex justify-end gap-x-2">
                                <a href="{{ route('websites.show', $website) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-eye"></i>
                                </a>
                                <a href="{{ route('websites.edit', $website) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-pencil"></i>
                                </a>
                                <button type="button" wire:click="delete('{{ $website->id }}')"
                                    wire:confirm="Are you sure you want to delete this website?"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-red-600 text-white hover:bg-red-700">
                                    <i class="fa-thin fa-xmark"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                            @if ($search)
                                No websites found matching "{{ $search }}"
                            @else
                                No websites yet. <a href="{{ route('websites.create') }}"
                                    class="text-primary-600 hover:text-primary-700 font-medium dark:text-primary-400">Add
                                    your first website</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if ($websites->hasPages())
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800">
                {{ $websites->links() }}
            </div>
        @endif
    </div>

    <div wire:loading class="fixed inset-0 bg-zinc-900/50 flex items-center justify-center z-50">
        <div class="animate-spin inline-block size-8 border-[3px] border-current border-t-transparent text-primary-500 rounded-full"
            role="status">
            <span class="sr-only">Loading...</span>
        </div>
    </div>
</div>
