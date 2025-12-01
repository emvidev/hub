<div>
    <div class="bg-white border border-zinc-200 rounded-xl shadow-sm dark:bg-zinc-900 dark:border-zinc-800">
        <div class="p-6">
            <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">Update Password</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Ensure your account is using a long, random password
                to stay secure</p>

            <form class="mt-6 space-y-6">
                <div>
                    <label for="current_password" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                        Current Password
                    </label>
                    <input type="password" id="current_password" required
                        class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  dark:bg-zinc-800 dark:text-zinc-400">
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                        New Password
                    </label>
                    <input type="password" id="password" required
                        class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  dark:bg-zinc-800 dark:text-zinc-400">
                </div>

                <div>
                    <label for="password_confirmation"
                        class="block text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">
                        Confirm Password
                    </label>
                    <input type="password" id="password_confirmation" required
                        class="py-3 px-4 block w-full border border-zinc-300 dark:border-zinc-600 rounded-lg text-sm  dark:bg-zinc-800 dark:text-zinc-400">
                </div>

                <div>
                    <button type="submit"
                        class="py-2 px-4 inline-flex items-center gap-x-2 text-sm font-medium rounded-lg border border-transparent bg-primary-500 text-zinc-950 hover:bg-primary-600 focus:outline-none focus:bg-primary-600">
                        Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
