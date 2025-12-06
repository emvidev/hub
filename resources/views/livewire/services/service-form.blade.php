<div>
    <form wire:submit="save">
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                    {{ $service ? 'Edit Service' : 'Add New Service' }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $service ? 'Update service information' : 'Fill in the details to create a new service' }}</p>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Service
                        Name <span class="text-red-500">*</span></label>
                    <input type="text" id="name" wire:model="name" placeholder="Web Hosting"
                        class="py-2 px-3 block w-full border rounded-lg text-sm dark:bg-zinc-800 dark:text-zinc-400 @error('name') border-red-500 @else border-zinc-300 dark:border-zinc-600 @enderror">
                    @error('name')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="service_category"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Category <span
                            class="text-red-500">*</span></label>
                    <select id="service_category" wire:model="service_category"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('service_category') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="hosting">Hosting</option>
                        <option value="security">Security</option>
                        <option value="domain">Domain</option>
                        <option value="email">Email</option>
                        <option value="other">Other</option>
                    </select>
                    @error('service_category')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="type" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Type
                        <span class="text-red-500">*</span></label>
                    <select id="type" wire:model="type"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('type') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="managed">Managed</option>
                        <option value="unmanaged">Unmanaged</option>
                        <option value="premium">Premium</option>
                    </select>
                    @error('type')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800 flex justify-end gap-2">
                <a href="{{ route('services.index') }}" wire:navigate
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
