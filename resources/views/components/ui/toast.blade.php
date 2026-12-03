<div
    x-data="{
        shown: false,
        message: '',
        undoLabel: null,
        undoComponentId: null,
        undoMethod: null,
        undoParams: [],
        timer: null,
        show(detail) {
            if (this.timer) {
                window.clearTimeout(this.timer);
            }
            this.message = detail.message ?? '';
            this.undoLabel = detail.undoLabel ?? null;
            this.undoComponentId = detail.undoComponentId ?? null;
            this.undoMethod = detail.undoMethod ?? null;
            this.undoParams = detail.undoParams ?? [];
            this.shown = true;
            const duration = this.undoMethod ? 8000 : 3500;
            this.timer = window.setTimeout(() => {
                this.shown = false;
            }, duration);
        },
        triggerUndo() {
            if (!this.undoComponentId || !this.undoMethod) {
                return;
            }
            const component = window.Livewire?.find(this.undoComponentId);
            if (component) {
                component.call(this.undoMethod, ...(this.undoParams || []));
            }
            this.shown = false;
        }
    }"
    x-on:notify.window="show($event.detail)"
    x-show="shown"
    x-transition
    x-cloak
    class="fixed bottom-20 right-4 z-[60] flex max-w-sm items-center gap-3 rounded-xl bg-zinc-900 px-4 py-3 text-sm font-medium text-white shadow-xl lg:bottom-5 lg:right-5 dark:bg-white dark:text-zinc-900"
    role="status"
    aria-live="polite"
>
    <span x-text="message"></span>
    <template x-if="undoMethod">
        <button
            type="button"
            x-on:click="triggerUndo()"
            x-text="undoLabel || @js(__('Undo'))"
            class="shrink-0 rounded-md bg-white/15 px-2.5 py-1 text-xs font-semibold text-white transition-colors hover:bg-white/25 dark:bg-zinc-900/10 dark:text-zinc-900 dark:hover:bg-zinc-900/20"
        ></button>
    </template>
</div>
