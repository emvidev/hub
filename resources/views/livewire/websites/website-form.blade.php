<div>
    <form wire:submit="save">
        <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
            <div class="px-6 py-4 border-b border-zinc-200 dark:border-zinc-800">
                <h2 class="text-xl font-semibold text-zinc-800 dark:text-zinc-200">
                    {{ $website ? 'Edit Website' : 'Add New Website' }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $website ? 'Update website information' : 'Fill in the details to create a new website' }}</p>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label for="domain" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Domain
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="domain" wire:model="domain" placeholder="example.com"
                        class="py-2 px-3 block w-full border rounded-lg text-sm dark:bg-zinc-800 dark:text-zinc-400 @error('domain') border-red-500 @else border-zinc-300 dark:border-zinc-600 @enderror">
                    @error('domain')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="client_id"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Client <span
                            class="text-red-500">*</span></label>
                    <select id="client_id" wire:model="client_id"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('client_id') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="">Select a client</option>
                        @foreach ($clients as $client)
                            <option value="{{ $client->id }}">{{ $client->name }}</option>
                        @endforeach
                    </select>
                    @error('client_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="owner_id" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Owner
                        <span class="text-red-500">*</span></label>
                    <select id="owner_id" wire:model="owner_id"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('owner_id') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="">Select an owner</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                    @error('owner_id')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="status" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Status
                        <span class="text-red-500">*</span></label>
                    <select id="status" wire:model="status"
                        class="py-2.5 px-3 block w-full border rounded-lg text-sm focus:border-primary-500 focus:ring-primary-500 disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:border-zinc-700 dark:text-zinc-200 dark:focus:ring-primary-600 @error('status') border-red-500 dark:border-red-500 @else border-zinc-300 @enderror">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="suspended">Suspended</option>
                    </select>
                    @error('status')
                        <p class="text-sm text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="px-6 py-4 border-t border-zinc-200 dark:border-zinc-800 flex justify-end gap-2">
                <a href="{{ route('websites.index') }}" wire:navigate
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
