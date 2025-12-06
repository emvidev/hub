<div>
    <form wire:submit="save">
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                    {{ $invoice ? 'Edit Invoice' : 'Add New Invoice' }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $invoice ? 'Update invoice information' : 'Fill in the details to create a new invoice' }}</p>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label for="website_id"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Website <span
                            class="text-red-500">*</span></label>
                    <select id="website_id" wire:model.live="website_id"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('website_id') border-red-500 dark:border-red-500 @else border-zinc-300 dark:border-zinc-700 @enderror">
                        <option value="">Select a website</option>
                        @foreach ($websites as $website)
                            <option value="{{ $website->id }}">{{ $website->domain }} ({{ $website->client->name }})
                            </option>
                        @endforeach
                    </select>
                    @error('website_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="type"
                            class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Type <span
                                class="text-red-500">*</span></label>
                        <select id="type" wire:model.live="type"
                            class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('type') border-red-500 dark:border-red-500 @else border-zinc-300 dark:border-zinc-700 @enderror">
                            <option value="service">Service</option>
                            <option value="product">Product</option>
                            <option value="subscription">Subscription</option>
                        </select>
                        @error('type')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="status"
                            class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Status <span
                                class="text-red-500">*</span></label>
                        <select id="status" wire:model.live="status"
                            class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('status') border-red-500 dark:border-red-500 @else border-zinc-300 dark:border-zinc-700 @enderror">
                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                            <option value="overdue">Overdue</option>
                        </select>
                        @error('status')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
                <div>
                    <label for="due_date" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Due
                        Date</label>
                    <input type="date" id="due_date" wire:model.live="due_date"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('due_date') border-red-500 dark:border-red-500 @else border-zinc-300 dark:border-zinc-700 @enderror">
                    @error('due_date')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800 flex justify-end gap-2">
                <a href="{{ route('invoices.index') }}" wire:navigate
                    class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-zinc-300 dark:border-zinc-600 bg-white text-zinc-800 hover:bg-zinc-50 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700">
                    <i class="fa-thin fa-xmark"></i>
                </a>
                <button type="submit"
                    class="py-2 px-3 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600">
                    <i class="fa-thin fa-floppy-disk" wire:loading.remove wire:target="save"></i>
                    <i class="fa-thin fa-spinner-third animate-spin" wire:loading wire:target="save"></i>
                </button>
            </div>
        </div>
    </form>

    @if ($previewHtml)
        <div class="mt-6 bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-lg font-semibold text-zinc-800 dark:text-zinc-200">Invoice Preview</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Preview how the invoice will look</p>
            </div>
            <div class="p-6">
                <div class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden">
                    <iframe srcdoc="{{ htmlspecialchars($previewHtml) }}" class="w-full h-[600px] bg-white"></iframe>
                </div>
            </div>
        </div>
    @endif
</div>
