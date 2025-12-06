<div>
    <x-flash-message />
    <div
        class="bg-white border border-zinc-200 rounded-xl shadow-sm overflow-hidden dark:bg-zinc-900 dark:border-zinc-800">
        <div class="px-6 py-4 flex justify-between items-center border-b border-zinc-200 dark:border-zinc-800">
            <div>
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">Invoices</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Total: {{ number_format($totalInvoices) }}
                    ({{ $paidInvoices }} paid)</p>
            </div>
            <div class="flex gap-x-2">
                <input type="text" wire:model.live.debounce.300ms="search"
                    class="py-2 px-3 w-64 border border-zinc-300 dark:border-zinc-600 bg-white text-sm rounded-lg dark:bg-zinc-800 dark:text-zinc-300"
                    placeholder="Search...">
                <a href="{{ route('invoices.create') }}"
                    class="py-1.5 px-3 inline-flex items-center gap-x-1.5 text-sm font-medium rounded-lg bg-primary-500 text-zinc-950 hover:bg-primary-600">
                    <i class="fa-thin fa-plus"></i>
                </a>
            </div>
        </div>
        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
            <thead class="bg-zinc-50 dark:bg-zinc-800">
                <tr>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Invoice #</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Website</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Type</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Due Date</th>
                    <th class="px-6 py-3 text-start text-xs font-medium text-zinc-500 uppercase">Status</th>
                    <th class="px-6 py-3 text-end text-xs font-medium text-zinc-500 uppercase">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                @forelse ($invoices as $invoice)
                    <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/90">
                        <td class="px-6 py-4 text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            {{ $invoice->prefix }}-{{ $invoice->number }}</td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $invoice->website->domain }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">{{ ucfirst($invoice->type) }}
                        </td>
                        <td class="px-6 py-4 text-sm text-zinc-600 dark:text-zinc-400">
                            {{ $invoice->due_date?->format('M d, Y') ?? 'N/A' }}</td>
                        <td class="px-6 py-4 text-sm">
                            <span @class([
                                'px-2 py-0.5 text-xs font-semibold rounded',
                                'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' =>
                                    $invoice->status === 'paid',
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' =>
                                    $invoice->status === 'pending',
                                'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' =>
                                    $invoice->status === 'overdue',
                            ])>{{ ucfirst($invoice->status) }}</span>
                        </td>
                        <td class="px-6 py-4 text-end text-sm">
                            <div class="flex justify-end gap-x-2">
                                <a href="{{ route('invoices.show', $invoice) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-eye"></i>
                                </a>
                                <a href="{{ route('invoices.edit', $invoice) }}"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                                    <i class="fa-thin fa-pencil"></i>
                                </a>
                                <button type="button" wire:click="delete('{{ $invoice->id }}')"
                                    wire:confirm="Are you sure you want to delete this invoice?"
                                    class="inline-flex items-center gap-x-1.5 py-2 px-3 rounded-lg text-sm font-medium border border-transparent bg-red-600 text-white hover:bg-red-700">
                                    <i class="fa-thin fa-xmark"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-sm text-zinc-500">No invoices found</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if ($invoices->hasPages())
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800">{{ $invoices->links() }}</div>
        @endif
    </div>
</div>
