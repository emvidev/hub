@if (session()->has('success') ||
        session()->has('error') ||
        session()->has('warning') ||
        session()->has('info') ||
        session()->has('message'))
    <div class="mb-6">
        @if (session()->has('success'))
            <div
                class="flex items-center gap-x-3 p-4 bg-green-50 border border-green-200 rounded-xl dark:bg-green-900/20 dark:border-green-800">
                <div class="shrink-0">
                    <i class="fa-thin fa-circle-check text-lg text-green-600 dark:text-green-400"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-green-800 dark:text-green-200">{{ session('success') }}</p>
                </div>
                <button type="button"
                    class="shrink-0 text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-200"
                    onclick="this.parentElement.parentElement.remove()">
                    <i class="fa-thin fa-xmark text-lg"></i>
                </button>
            </div>
        @endif

        @if (session()->has('error'))
            <div
                class="flex items-center gap-x-3 p-4 bg-red-50 border border-red-200 rounded-xl dark:bg-red-900/20 dark:border-red-800">
                <div class="shrink-0">
                    <i class="fa-thin fa-circle-exclamation text-lg text-red-600 dark:text-red-400"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-red-800 dark:text-red-200">{{ session('error') }}</p>
                </div>
                <button type="button"
                    class="shrink-0 text-red-600 hover:text-red-800 dark:text-red-400 dark:hover:text-red-200"
                    onclick="this.parentElement.parentElement.remove()">
                    <i class="fa-thin fa-xmark text-lg"></i>
                </button>
            </div>
        @endif

        @if (session()->has('warning'))
            <div
                class="flex items-center gap-x-3 p-4 bg-yellow-50 border border-yellow-200 rounded-xl dark:bg-yellow-900/20 dark:border-yellow-800">
                <div class="shrink-0">
                    <i class="fa-thin fa-triangle-exclamation text-lg text-yellow-600 dark:text-yellow-400"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-yellow-800 dark:text-yellow-200">{{ session('warning') }}</p>
                </div>
                <button type="button"
                    class="shrink-0 text-yellow-600 hover:text-yellow-800 dark:text-yellow-400 dark:hover:text-yellow-200"
                    onclick="this.parentElement.parentElement.remove()">
                    <i class="fa-thin fa-xmark text-lg"></i>
                </button>
            </div>
        @endif

        @if (session()->has('info'))
            <div
                class="flex items-center gap-x-3 p-4 bg-blue-50 border border-blue-200 rounded-xl dark:bg-blue-900/20 dark:border-blue-800">
                <div class="shrink-0">
                    <i class="fa-thin fa-circle-info text-lg text-blue-600 dark:text-blue-400"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-blue-800 dark:text-blue-200">{{ session('info') }}</p>
                </div>
                <button type="button"
                    class="shrink-0 text-blue-600 hover:text-blue-800 dark:text-blue-400 dark:hover:text-blue-200"
                    onclick="this.parentElement.parentElement.remove()">
                    <i class="fa-thin fa-xmark text-lg"></i>
                </button>
            </div>
        @endif

        @if (session()->has('message'))
            <div
                class="flex items-center gap-x-3 p-4 bg-primary-50 border border-primary-200 rounded-xl dark:bg-primary-900/20 dark:border-primary-800">
                <div class="shrink-0">
                    <i class="fa-thin fa-circle-check text-lg text-primary-600 dark:text-primary-400"></i>
                </div>
                <div class="flex-1">
                    <p class="text-sm text-primary-800 dark:text-primary-200">{{ session('message') }}</p>
                </div>
                <button type="button"
                    class="shrink-0 text-primary-600 hover:text-primary-800 dark:text-primary-400 dark:hover:text-primary-200"
                    onclick="this.parentElement.parentElement.remove()">
                    <i class="fa-thin fa-xmark text-lg"></i>
                </button>
            </div>
        @endif
    </div>
@endif
