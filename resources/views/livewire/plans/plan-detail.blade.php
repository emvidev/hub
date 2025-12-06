<div>
    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">{{ $plan->name }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Plan Details</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('plans.edit', $plan) }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                <i class="fa-thin fa-pencil"></i>
            </a>
            <a href="{{ route('plans.index') }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-zinc-200 bg-white text-zinc-800 hover:bg-zinc-50 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                <i class="fa-thin fa-arrow-left"></i>
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Main Info -->
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
            <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Plan Information</h2>
            <dl class="space-y-4">
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Plan Name</dt>
                    <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $plan->name }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Service</dt>
                    <dd class="mt-1 text-sm">
                        <a href="{{ route('services.show', $plan->service) }}"
                            class="text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $plan->service->name }}</a>
                    </dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Price</dt>
                    <dd class="mt-1 text-2xl font-bold text-zinc-900 dark:text-white">
                        ${{ number_format($plan->price, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Billing Cycle</dt>
                    <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ ucfirst($plan->billing_cycle) }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Status</dt>
                    <dd class="mt-1">
                        @if ($plan->is_active)
                            <span
                                class="px-2 py-0.5 text-xs font-semibold rounded bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200">Active</span>
                        @else
                            <span
                                class="px-2 py-0.5 text-xs font-semibold rounded bg-zinc-100 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">Inactive</span>
                        @endif
                    </dd>
                </div>
                @if ($plan->options)
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Options</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">
                            <pre class="text-xs bg-zinc-50 dark:bg-zinc-800 p-3 rounded">{{ json_encode($plan->options, JSON_PRETTY_PRINT) }}</pre>
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        <!-- Service Info -->
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
            <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Service Details</h2>
            <dl class="space-y-4">
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Service Name</dt>
                    <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $plan->service->name }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Category</dt>
                    <dd class="mt-1 text-sm text-zinc-900 dark:text-white">
                        {{ ucfirst($plan->service->service_category) }}</dd>
                </div>
                <div>
                    <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Type</dt>
                    <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ ucfirst($plan->service->type) }}</dd>
                </div>
            </dl>
        </div>
    </div>
</div>
