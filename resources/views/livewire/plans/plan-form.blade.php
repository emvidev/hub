<div>
    <form wire:submit="save">
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                    {{ $plan ? 'Edit Plan' : 'Add New Plan' }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $plan ? 'Update plan information' : 'Fill in the details to create a new plan' }}</p>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Plan
                        Name <span class="text-red-500">*</span></label>
                    <input type="text" id="name" wire:model="name" placeholder="Basic Plan"
                        class="py-2 px-3 block w-full border rounded-lg text-sm dark:bg-zinc-800 dark:text-zinc-400 @error('name') border-red-500 @else border-zinc-300 dark:border-zinc-600 @enderror">
                    @error('name')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="service_id"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Service <span
                            class="text-red-500">*</span></label>
                    <select id="service_id" wire:model="service_id"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('service_id') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="">Select a service</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->id }}">{{ $service->name }}</option>
                        @endforeach
                    </select>
                    @error('service_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="price"
                            class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Price <span
                                class="text-red-500">*</span></label>
                        <input type="number" id="price" wire:model="price" step="0.01" min="0"
                            placeholder="0.00"
                            class="py-2 px-3 block w-full border rounded-lg text-sm dark:bg-zinc-800 dark:text-zinc-400 @error('price') border-red-500 @else border-zinc-300 dark:border-zinc-600 @enderror">
                        @error('price')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="billing_cycle"
                            class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Billing Cycle <span
                                class="text-red-500">*</span></label>
                        <select id="billing_cycle" wire:model="billing_cycle"
                            class="py-2 px-3 block w-full border rounded-lg text-sm dark:bg-zinc-800 dark:text-zinc-400 @error('billing_cycle') border-red-500 @else border-zinc-300 dark:border-zinc-600 @enderror">
                            <option value="monthly">Monthly</option>
                            <option value="quarterly">Quarterly</option>
                            <option value="semi-annually">Semi-Annually</option>
                            <option value="annually">Annually</option>
                        </select>
                        @error('billing_cycle')
                            <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
                <div>
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" wire:model="is_active" class="sr-only peer">
                        <div
                            class="relative w-11 h-6 bg-zinc-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-primary-300 dark:peer-focus:ring-primary-800 rounded-full peer dark:bg-zinc-700 peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-zinc-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-zinc-600 peer-checked:bg-primary-500">
                        </div>
                        <span class="ms-3 text-sm font-medium text-zinc-700 dark:text-zinc-300">Active Plan</span>
                    </label>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800 flex justify-end gap-2">
                <a href="{{ route('plans.index') }}" wire:navigate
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
</div>
