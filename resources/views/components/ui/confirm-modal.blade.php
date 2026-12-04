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
    x-trap.noscroll.inert="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center overflow-y-auto p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="confirm-modal-title"
>
    <button
        type="button"
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/60 backdrop-blur-[1px]"
        aria-label="{{ __('Close dialog') }}"
        @click="cancel()"
    ></button>

    <div
        x-show="open"
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 scale-95 translate-y-1"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-1"
        class="relative z-10 flex w-full max-w-md flex-col overflow-hidden rounded-2xl border border-border-subtle bg-surface shadow-xl"
    >
        <div class="flex items-start gap-3.5 px-6 pt-6 pb-4">
            <div
                :class="variant === 'danger'
                    ? 'bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400'
                    : 'bg-accent/10 text-accent'"
                class="flex size-10 shrink-0 items-center justify-center rounded-xl"
                aria-hidden="true"
            >
                <span x-show="variant === 'danger'"><x-ui.icon name="x-circle" /></span>
                <span x-show="variant !== 'danger'"><x-ui.icon name="circle-info" /></span>
            </div>

            <div class="min-w-0 flex-1 space-y-1.5">
                <h2 id="confirm-modal-title" class="text-base font-semibold text-ink" x-text="title"></h2>
                <p class="text-sm leading-6 text-ink-muted" x-text="message"></p>
            </div>
        </div>

        <div class="flex justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
            <x-ui.button type="button" variant="outline" @click="cancel()">{{ __('Cancel') }}</x-ui.button>
            <button
                type="button"
                @click="confirm()"
                :class="variant === 'danger'
                    ? 'bg-red-600 text-white hover:bg-red-700 focus-visible:ring-red-500'
                    : 'bg-accent text-accent-foreground hover:bg-accent-hover focus-visible:ring-accent'"
                class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-medium shadow-xs transition-colors duration-150 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-canvas"
            >
                <x-ui.icon name="check" />
                <span x-text="confirmLabel"></span>
            </button>
        </div>
    </div>
</div>
