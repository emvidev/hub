<div>
    @if (session('success'))
        <div
            class="mb-4 p-4 bg-green-100 border border-green-200 text-green-800 rounded-lg dark:bg-green-900 dark:border-green-800 dark:text-green-200">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div
            class="mb-4 p-4 bg-red-100 border border-red-200 text-red-800 rounded-lg dark:bg-red-900 dark:border-red-800 dark:text-red-200">
            {{ session('error') }}
        </div>
    @endif

    <div class="flex justify-between items-center mb-6">
        <div>
            <h1 class="text-2xl font-semibold text-zinc-900 dark:text-white">
                {{ $invoice->prefix }}-{{ $invoice->number }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">Invoice Details</p>
        </div>
        <div class="flex gap-2">
            <button wire:click="togglePreview" type="button"
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-zinc-600 text-white hover:bg-zinc-700">
                <i class="fa-thin fa-file-invoice"></i>
            </button>
            <button wire:click="sendInvoice" type="button"
                wire:confirm="Send this invoice to {{ $invoice->website->client->email }}?"
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-blue-600 text-white hover:bg-blue-700">
                <i class="fa-thin fa-paper-plane"></i>
            </button>
            <a href="{{ route('invoices.edit', $invoice) }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                <i class="fa-thin fa-pencil"></i>
            </a>
            <a href="{{ route('invoices.index') }}" wire:navigate
                class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-zinc-200 bg-white text-zinc-800 hover:bg-zinc-50 dark:bg-zinc-900 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800">
                <i class="fa-thin fa-arrow-left"></i>
            </a>
        </div>
    </div>

    @if ($showPreview)
        <div
            class="mb-6 bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
            <div class="flex justify-between items-center mb-4">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200">Invoice Preview</h2>
                <button wire:click="togglePreview" type="button"
                    class="py-1 px-2 inline-flex items-center gap-x-1 text-sm font-medium rounded-lg border border-zinc-300 dark:border-zinc-600 text-zinc-800 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                    <i class="fa-thin fa-xmark"></i>
                </button>
            </div>
            <div class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden">
                <iframe srcdoc="{{ htmlspecialchars($previewHtml) }}" class="w-full h-[600px]"></iframe>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Info -->
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Invoice Information</h2>
                <dl class="grid grid-cols-2 gap-4">
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Invoice Number</dt>
                        <dd class="mt-1 text-sm font-mono text-zinc-900 dark:text-white">
                            {{ $invoice->prefix }}-{{ $invoice->number }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Status</dt>
                        <dd class="mt-1">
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
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Type</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ ucfirst($invoice->type) }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Currency</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">{{ $invoice->currency }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Due Date</dt>
                        <dd class="mt-1 text-sm text-zinc-900 dark:text-white">
                            {{ $invoice->due_date ? $invoice->due_date->format('M d, Y') : 'N/A' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Website</dt>
                        <dd class="mt-1 text-sm">
                            <a href="{{ route('websites.show', $invoice->website) }}"
                                class="text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $invoice->website->domain }}</a>
                        </dd>
                    </div>
                </dl>
            </div>

            @if ($invoice->client_meta)
                <div
                    class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                    <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Client Metadata</h2>
                    <pre class="text-xs bg-zinc-50 dark:bg-zinc-800 p-4 rounded overflow-auto">{{ json_encode($invoice->client_meta, JSON_PRETTY_PRINT) }}</pre>
                </div>
            @endif
        </div>

        <!-- Sidebar -->
        <div class="space-y-6">
            <!-- Website Info -->
            <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800 p-6">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200 mb-4">Website</h2>
                <div class="space-y-3">
                    <div>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Domain</p>
                        <a href="{{ route('websites.show', $invoice->website) }}"
                            class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $invoice->website->domain }}</a>
                    </div>
                    <div>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Client</p>
                        <a href="{{ route('clients.show', $invoice->website->client) }}"
                            class="text-sm font-medium text-primary-600 hover:text-primary-700 dark:text-primary-400">{{ $invoice->website->client->name }}</a>
                    </div>
                    <div>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Owner</p>
                        <p class="text-sm text-zinc-900 dark:text-white">{{ $invoice->website->owner->name }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
