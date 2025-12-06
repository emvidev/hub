<div>
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ $service->name }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Service Details</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('services.edit', $service) }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                <i class="fa-thin fa-pencil"></i>
            </a>
            <a href="{{ route('services.index') }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-zinc-200 bg-white text-zinc-800 hover:bg-zinc-50 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                <i class="fa-thin fa-arrow-left"></i>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Info -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Service Information</h2>
                <dl class="grid grid-cols-2 gap-4">
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Service Name</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $service->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Category</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ ucfirst($service->service_category) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Type</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ ucfirst($service->type) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Total Plans</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $service->plans->count() }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Plans -->
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Plans
                    ({{ $service->plans->count() }})</h2>
                @forelse ($service->plans as $plan)
                    <div class="flex justify-between items-center py-3 border-b border-zinc-200 dark:border-zinc-700">
                        <div>
                            <a href="{{ route('plans.show', $plan) }}"
                                class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $plan->name }}</a>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ ucfirst($plan->billing_cycle) }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-zinc-900 dark:text-white">
                                ${{ number_format($plan->price, 2) }}</p>
                            @if ($plan->is_active)
                                <span
                                    class="text-xs px-2 py-0.5 bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200 rounded">Active</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No plans created yet</p>
                @endforelse
            </div>
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">
            <!-- Websites Using This Service -->
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Websites
                    ({{ $service->websites->count() }})</h2>
                @forelse ($service->websites()->limit(5)->get() as $website)
                    <div class="py-2 border-b border-zinc-200 dark:border-zinc-700 last:border-0">
                        <a href="{{ route('websites.show', $website) }}"
                            class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $website->domain }}</a>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $website->client->name }}</p>
                    </div>
                @empty
                    <p class="text-sm text-zinc-500 dark:text-zinc-400">No websites using this service</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
