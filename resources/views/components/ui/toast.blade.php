<div
    x-data="{ shown: false, message: '' }"
    x-on:notify.window="message = $event.detail.message; shown = true; window.setTimeout(() => shown = false, 3500)"
    x-show="shown"
    x-transition
    x-cloak
    class="fixed bottom-5 right-5 z-[60] max-w-sm rounded-xl bg-zinc-900 px-4 py-3 text-sm font-medium text-white shadow-xl dark:bg-white dark:text-zinc-900"
    role="status"
    aria-live="polite"
    x-text="message"
></div>
