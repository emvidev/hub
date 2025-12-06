<div>
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ $website->domain }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Website Details</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('websites.edit', $website) }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                <i class="fa-thin fa-pencil"></i>
            </a>
            <a href="{{ route('websites.index') }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-zinc-200 bg-white text-zinc-800 hover:bg-zinc-50 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                <i class="fa-thin fa-arrow-left"></i>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Info -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Website Information</h2>
                <dl class="grid grid-cols-2 gap-4">
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Domain</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $website->domain }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Status</dt>
                        <dd class="mt-1">
                            <span @class([
                                'px-2 py-0.5 text-xs font-semibold rounded',
                                'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' =>
                                    $website->status === 'active',
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' =>
                                    $website->status === 'inactive',
                                'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' =>
                                    $website->status === 'suspended',
                            ])>
                                {{ ucfirst($website->status) }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Client</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">
                            <a href="{{ route('clients.show', $website->client) }}"
                                class="text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $website->client->name }}</a>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Owner</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $website->owner->name }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Services -->
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Services
                    ({{ $website->services->count() }})</h2>
                @forelse ($website->services as $service)
                    <div class="flex justify-between items-center py-3 border-b border-zinc-200 dark:border-zinc-700">
                        <div>
                            <a href="{{ route('services.show', $service) }}"
                                class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $service->name }}</a>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ ucfirst($service->service_category) }}
                                - {{ ucfirst($service->type) }}</p>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No services attached</p>
                @endforelse
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">
            <!-- Invoices -->
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Recent Invoices</h2>
                @forelse ($website->invoices()->latest()->limit(5)->get() as $invoice)
                    <div class="py-2 border-b border-zinc-200 dark:border-zinc-700 last:border-0">
                        <a href="{{ route('invoices.show', $invoice) }}"
                            class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $invoice->prefix }}-{{ $invoice->number }}</a>
                        <div class="flex justify-between items-center mt-1">
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ ucfirst($invoice->type) }}</span>
                            <span @class([
                                'px-2 py-0.5 text-xs font-semibold rounded',
                                'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200' =>
                                    $invoice->status === 'paid',
                                'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200' =>
                                    $invoice->status === 'pending',
                                'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200' =>
                                    $invoice->status === 'overdue',
                            ])>
                                {{ ucfirst($invoice->status) }}
                            </span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No invoices</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
