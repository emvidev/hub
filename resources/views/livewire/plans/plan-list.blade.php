<div>
    <x-flash-message />
    <div
        class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
        <div class="px-6 py-4 flex justify-between items-center border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">Plans</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Total: {{ number_format($totalPlans) }}
                    ({{ $activePlans }} active)</p>
            </div>
            <div class="flex gap-x-2"><input type="text" wire:model.live.debounce.300ms="search"
                    class="py-2 px-3 w-64 border border-zinc-300 dark:border-zinc-600 bg-white text-sm rounded-lg dark:bg-zinc-800 dark:text-zinc-300"
                    placeholder="Search..."><a href="{{ route('plans.create') }}"
                    class="py-1.5 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg bg-primary-500 text-zinc-950 hover:bg-primary-600"><i
                        class="fa-thin fa-plus"></i></a></div>
        </div>
        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Name</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Service</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Price</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Billing</th>
                    <th class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($plans as $plan)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/90">
                        <td class="px-6 py-4 text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $plan->name }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $plan->service->name }}</td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">
                            ${{ number_format($plan->price, 2) }}</td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ ucfirst($plan->billing_cycle) }}</td>
                        <td class="px-6 py-4 text-end text-sm">
                            <div class="flex justify-end gap-x-2"><a href="{{ route('plans.show', $plan) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600"><i
                                        class="fa-thin fa-eye"></i></a><a href="{{ route('plans.edit', $plan) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600"><i
                                        class="fa-thin fa-pencil"></i></a><button type="button"
                                    wire:click="delete('{{ $plan->id }}')"
                                    wire:confirm="Are you sure you want to delete this plan?"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-red-600 text-white hover:bg-red-700"><i
                                        class="fa-thin fa-xmark"></i></button></div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-zinc-500">No plans found</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if ($plans->hasPages())
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800">{{ $plans->links() }}</div>
        @endif
    </div>
</div>
