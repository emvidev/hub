<div class="flex gap-6" x-data="{ tab: 'websites' }">
    <!-- Left Sidebar - Client Overview (wider) -->
    <div class="w-[600px] shrink-0">
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 overflow-hidden">
            <!-- Avatar Section -->
            <div
                class="bg-linear-to-br from-zinc-50 to-zinc-100 dark:from-zinc-800 dark:to-zinc-900 p-6 text-center border-b border-zinc-200 dark:border-zinc-700">
                <div
                    class="size-24 mx-auto rounded-full bg-primary-500 text-zinc-950 flex items-center justify-center mb-4 shadow-lg">
                    <span class="text-3xl font-bold">{{ strtoupper(substr($client->name, 0, 1)) }}</span>
                </div>
                <h3 class="text-xl font-bold text-zinc-900 dark:text-white">{{ $client->name }}</h3>
                <p class="text-sm text-zinc-500 dark:text-zinc-400 mt-1">Client</p>
            </div>

            <!-- Stats Summary -->
            <div class="p-6 grid grid-cols-2 gap-4 border-b border-zinc-200 dark:border-zinc-700">
                <div class="text-center p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                    <p class="text-2xl font-bold text-zinc-900 dark:text-white">{{ $websites->count() }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Websites</p>
                </div>
                <div class="text-center p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                    <p class="text-2xl font-bold text-zinc-900 dark:text-white">{{ $services->count() }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Services</p>
                </div>
                <div class="text-center p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                    <p class="text-2xl font-bold text-zinc-900 dark:text-white">{{ $plans->count() }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Plans</p>
                </div>
                <div class="text-center p-3 bg-zinc-50 dark:bg-zinc-800/50 rounded-lg">
                    <p class="text-2xl font-bold text-zinc-900 dark:text-white">{{ $invoices->count() }}</p>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 mt-1">Invoices</p>
                </div>
            </div>

            <!-- Contact Info -->
            <div class="p-6 space-y-4">
                <div class="flex items-start gap-3">
                    <i class="fa-thin fa-envelope text-zinc-400 dark:text-zinc-500 text-sm mt-0.5"></i>
                    <div class="flex-1 min-w-0">
                        <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">Email</p>
                        <p class="text-sm text-zinc-900 dark:text-white break-words">{{ $client->email }}</p>
                    </div>
                </div>
                @if ($client->phone)
                    <div class="flex items-start gap-3">
                        <i class="fa-thin fa-phone text-zinc-400 dark:text-zinc-500 text-sm mt-0.5"></i>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">Phone</p>
                            <p class="text-sm text-zinc-900 dark:text-white">{{ $client->phone }}</p>
                        </div>
                    </div>
                @endif
                @if ($client->address)
                    <div class="flex items-start gap-3">
                        <i class="fa-thin fa-location-dot text-zinc-400 dark:text-zinc-500 text-sm mt-0.5"></i>
                        <div class="flex-1 min-w-0">
                            <p class="text-xs text-zinc-400 dark:text-zinc-500 mb-0.5">Address</p>
                            <p class="text-sm text-zinc-900 dark:text-white">{{ $client->address }}</p>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Right Content - Tabs (full width) -->
    <div class="flex-1 min-w-0">
        <!-- Tabs -->
        <div class="border-b border-zinc-200 dark:border-zinc-700 mb-6">
            <nav class="flex gap-x-2">
                <button @click="tab = 'websites'" type="button"
                    :class="tab === 'websites' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                        'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                    class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                    Websites
                </button>
                <button @click="tab = 'services'" type="button"
                    :class="tab === 'services' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                        'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                    class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                    Services
                </button>
                <button @click="tab = 'plans'" type="button"
                    :class="tab === 'plans' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                        'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                    class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                    Plans
                </button>
                <button @click="tab = 'invoices'" type="button"
                    :class="tab === 'invoices' ? 'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' :
                        'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white'"
                    class="px-4 py-2 text-sm font-medium rounded-t-lg transition-colors">
                    Invoices
                </button>
            </nav>
        </div>

        <!-- Tab Content -->
        <div class="bg-white dark:bg-zinc-900 rounded-xl border border-zinc-200 dark:border-zinc-800 overflow-hidden">
            <div x-show="tab === 'websites'">
                <!-- Websites Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                        <thead class="bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Domain</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Status</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Owner</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse($websites as $website)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $website->domain }}</td>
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
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $website->owner->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-end text-sm font-medium">
                                        <button
                                            class="text-zinc-600 dark:text-zinc-400 hover:text-primary-500 dark:hover:text-primary-500">
                                            <i class="fa-thin fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4"
                                        class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                        No websites found
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div x-show="tab === 'services'" style="display: none;">
                <!-- Services Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                        <thead class="bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Name</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Category</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Type</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse($services as $service)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $service->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $service->service_category }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $service->type }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-end text-sm font-medium">
                                        <button
                                            class="text-zinc-600 dark:text-zinc-400 hover:text-primary-500 dark:hover:text-primary-500">
                                            <i class="fa-thin fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4"
                                        class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                        No services found
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div x-show="tab === 'plans'" style="display: none;">
                <!-- Plans Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                        <thead class="bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Name</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Price</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Billing Cycle</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse($plans as $plan)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $plan->name }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        <span
                                            class="px-2 py-0.5 bg-primary-500 text-zinc-950 text-xs font-semibold rounded">{{ $plan->currency ?? '$' }}{{ number_format($plan->price, 2) }}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ ucfirst($plan->billing_cycle) }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-end text-sm font-medium">
                                        <button
                                            class="text-zinc-600 dark:text-zinc-400 hover:text-primary-500 dark:hover:text-primary-500">
                                            <i class="fa-thin fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4"
                                        class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                        No plans found
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div x-show="tab === 'invoices'" style="display: none;">
                <!-- Invoices Table -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                        <thead class="bg-zinc-50 dark:bg-zinc-800">
                            <tr>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Invoice #</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Website</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Status</th>
                                <th scope="col"
                                    class="px-6 py-3 text-start text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Due Date</th>
                                <th scope="col"
                                    class="px-6 py-3 text-end text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @forelse($invoices as $invoice)
                                <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-zinc-900 dark:text-white">
                                        {{ $invoice->prefix }}-{{ $invoice->number }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $invoice->website->domain }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        <span @class([
                                            'px-2 py-0.5 text-xs font-semibold rounded',
                                            'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' =>
                                                $invoice->status === 'paid',
                                            'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' =>
                                                $invoice->status === 'pending',
                                            'bg-zinc-100 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200' =>
                                                $invoice->status === 'draft',
                                            'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' =>
                                                $invoice->status === 'overdue',
                                            'bg-zinc-300 text-zinc-800 dark:bg-zinc-700 dark:text-zinc-300' =>
                                                $invoice->status === 'cancelled',
                                        ])>
                                            {{ ucfirst($invoice->status) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-zinc-500 dark:text-zinc-400">
                                        {{ $invoice->due_date?->format('M d, Y') ?? 'N/A' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-end text-sm font-medium">
                                        <button
                                            class="text-zinc-600 dark:text-zinc-400 hover:text-primary-500 dark:hover:text-primary-500">
                                            <i class="fa-thin fa-eye"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5"
                                        class="px-6 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                        No invoices found
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
