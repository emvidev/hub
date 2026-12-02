<div
    x-data="{
        open: false,
        title: '',
        message: '',
        confirmLabel: @js(__('Confirm')),
        variant: 'primary',
        componentId: null,
        method: null,
        params: [],
        callback: null,
        show(detail) {
            this.title = detail.title || @js(__('Are you sure?'));
            this.message = detail.message || '';
            this.confirmLabel = detail.confirmLabel || @js(__('Confirm'));
            this.variant = detail.variant || 'primary';
            this.componentId = detail.componentId || null;
            this.method = detail.method || null;
            this.params = Array.isArray(detail.params) ? detail.params : [];
            this.callback = typeof detail.onConfirm === 'function' ? detail.onConfirm : null;
            this.open = true;
        },
        confirm() {
            const componentId = this.componentId;
            const method = this.method;
            const params = this.params;
            const fn = this.callback;
            this.open = false;
            this.componentId = null;
            this.method = null;
            this.params = [];
            this.callback = null;

            if (componentId && method && window.Livewire) {
                const component = window.Livewire.find(componentId);
                if (component) {
                    component.call(method, ...params);

                    return;
                }
            }

            if (fn) fn();
        },
        cancel() {
            this.open = false;
            this.componentId = null;
            this.method = null;
            this.params = [];
            this.callback = null;
        }
    }"
    x-on:confirm-action.window="show($event.detail)"
    x-on:keydown.escape.window="if (open) cancel()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto p-4"
    role="dialog"
    aria-modal="true"
>
    <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close dialog') }}" @click="cancel()"></button>

    <div class="relative z-10 flex w-full max-w-md flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-900">
        <div class="border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <h2 class="text-base font-semibold text-zinc-950 dark:text-white" x-text="title"></h2>
        </div>

        <div class="px-6 py-5">
            <p class="text-sm leading-6 text-zinc-600 dark:text-zinc-300" x-text="message"></p>
        </div>

        <div class="flex justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.button type="button" variant="ghost" icon="xmark" @click="cancel()">{{ __('Cancel') }}</x-ui.button>
            <button
                type="button"
                @click="confirm()"
                :class="variant === 'danger'
                    ? 'bg-red-600 text-white hover:bg-red-700 focus-visible:ring-red-500'
                    : 'bg-indigo-600 text-white hover:bg-indigo-700 focus-visible:ring-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400'"
                class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg px-4 text-sm font-medium shadow-xs transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-zinc-950"
            >
                <x-ui.icon name="check" />
                <span x-text="confirmLabel"></span>
            </button>
        </div>
    </div>
</div>
