<div>
    <!-- Card -->
    <div
        class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
        <!-- Header -->
        <div class="px-6 py-4 flex justify-between items-center border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                    Clients
                </h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    Manage your clients
                </p>
            </div>

            <div class="flex gap-x-2">
                <!-- Search -->
                <div class="relative">
                    <input type="text" wire:model.live.debounce.300ms="search"
                        class="py-2 px-3 ps-9 pe-3 w-64 border border-zinc-300 dark:border-zinc-600 bg-white text-sm rounded-lg dark:bg-zinc-800 dark:text-zinc-300 placeholder:text-zinc-400"
                        placeholder="Search clients...">
                    <div class="absolute inset-y-0 start-0 flex items-center pointer-events-none ps-3">
                        <i class="fa-thin fa-magnifying-glass text-zinc-400"></i>
                    </div>
                </div>

                <a href="{{ route('clients.create') }}"
                    class="py-1.5 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 whitespace-nowrap">
                    <i class="fa-thin fa-plus"></i>
                    Add client
                </a>
            </div>
        </div>
        <!-- End Header -->

        @if (session()->has('message'))
            <div
                class="px-6 py-3 bg-primary-50 border-b border-primary-200 dark:bg-primary-900/20 dark:border-primary-800">
                <p class="text-sm text-primary-800 dark:text-primary-200">{{ session('message') }}</p>
            </div>
        @endif

        <!-- Table -->
        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Name
                    </th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Email
                    </th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Phone
                    </th>
                    <th scope="col"
                        class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Address
                    </th>
                    <th scope="col"
                        class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase dark:text-zinc-500">
                        Actions
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($clients as $client)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/90">
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $client->name }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $client->email ?? '—' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $client->phone ?? '—' }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ Str::limit($client->address, 50) ?? '—' }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-end text-sm">
                            <div class="flex justify-end gap-x-2">
                                <a href="{{ route('clients.edit', $client) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-pencil"></i>
                                </a>
                                <button type="button" wire:click="delete('{{ $client->id }}')"
                                    wire:confirm="Are you sure you want to delete this client?"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-red-600 text-white hover:bg-red-700 dark:bg-red-600 dark:hover:bg-red-700">
                                    <i class="fa-thin fa-xmark"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                            @if ($search)
                                No clients found matching "{{ $search }}"
                            @else
                                No clients yet. <a href="{{ route('clients.create') }}"
                                    class="text-primary-600 hover:text-primary-700 font-medium dark:text-primary-400">Add
                                    your first client</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <!-- End Table -->

        <!-- Footer -->
        @if ($clients->hasPages())
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800">
                {{ $clients->links() }}
            </div>
        @endif
        <!-- End Footer -->
    </div>
    <!-- End Card -->

    <div wire:loading class="fixed inset-0 bg-zinc-900/50 flex items-center justify-center z-50">
        <div class="animate-spin inline-block size-8 border-[3px] border-current border-t-transparent text-primary-500 rounded-full"
            role="status" aria-label="loading">
            <span class="sr-only">Loading...</span>
        </div>
    </div>
</div>
