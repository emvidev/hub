<div>
    <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
        <div class="p-6">
            <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">Profile Information</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Update your name and email address</p>

            <form wire:submit="updateProfileInformation" class="mt-6 space-y-6">
                <!-- Name -->
                <div>
                    <label for="name" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                        Name
                    </label>
                    <input type="text" wire:model="name" id="name" required autofocus autocomplete="name"
                        class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
                    @error('name')
                        <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Email -->
                <div>
                    <label for="email" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                        Email address
                    </label>
                    <input type="email" wire:model="email" id="email" required autocomplete="email"
                        class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  disabled:opacity-50 disabled:pointer-events-none dark:bg-zinc-800 dark:text-zinc-400 dark:placeholder-zinc-500 dark:focus:ring-zinc-600">
                    @error('email')
                        <p class="text-xs text-red-600 mt-2">{{ $message }}</p>
                    @enderror

                    @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !auth()->user()->hasVerifiedEmail())
                        <div
                            class="mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg dark:bg-yellow-900/10 dark:border-yellow-900/50">
                            <p class="text-sm text-yellow-800 dark:text-yellow-200">
                                Your email address is unverified.
                                <button type="button" wire:click.prevent="resendVerificationNotification"
                                    class="font-medium underline hover:no-underline">
                                    Click here to re-send the verification email.
                                </button>
                            </p>

                            @if (session('status') === 'verification-link-sent')
                                <p class="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                                    A new verification link has been sent to your email address.
                                </p>
                            @endif
                        </div>
                    @endif
                </div>

                <!-- Actions -->
                <div class="flex items-center gap-4">
                    <button type="submit"
                        class="py-2 px-4 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 focus:outline-none focus:bg-primary-600 disabled:opacity-50 disabled:pointer-events-none">
                        Save
                    </button>

                    @if (session('status') === 'profile-updated')
                        <p class="text-sm text-green-600 dark:text-green-400">Saved.</p>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>
