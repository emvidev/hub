<div>
    <x-flash-message />
    <div
        class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
        <div class="px-6 py-4 flex justify-between items-center border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">Services</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Total: {{ number_format($totalServices) }}</p>
            </div>
            <div class="flex gap-x-2">
                <input type="text" wire:model.live.debounce.300ms="search"
                    class="py-2 px-3 w-64 border border-zinc-300 dark:border-zinc-600 bg-white text-sm rounded-lg dark:bg-zinc-800 dark:text-zinc-300"
                    placeholder="Search services...">
                <a href="{{ route('services.create') }}"
                    class="py-1.5 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg bg-primary-500 text-zinc-950 hover:bg-primary-600">
                    <i class="fa-thin fa-plus"></i>
                </a>
            </div>
        </div>
        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Name</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Category</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Type</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Plans</th>
                    <th class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($services as $service)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/90">
                        <td class="px-6 py-4 text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $service->name }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ ucfirst($service->service_category) }}</td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">{{ ucfirst($service->type) }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $service->plans_count }}</td>
                        <td class="px-6 py-4 text-end text-sm">
                            <div class="flex justify-end gap-x-2">
                                <a href="{{ route('services.show', $service) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-eye"></i>
                                </a>
                                <a href="{{ route('services.edit', $service) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-pencil"></i>
                                </a>
                                <button type="button" wire:click="delete('{{ $service->id }}')"
                                    wire:confirm="Are you sure you want to delete this service?"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-red-600 text-white hover:bg-red-700">
                                    <i class="fa-thin fa-xmark"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-zinc-500">No services found</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if ($services->hasPages())
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800">{{ $services->links() }}</div>
        @endif
    </div>
</div>
