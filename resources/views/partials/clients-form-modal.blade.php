<x-ui.modal wire:model="showClientModal" :flush="true" class="md:w-[34rem]">
    <form wire:submit="saveClient" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <x-ui.heading size="lg">{{ $editingClientId ? __('Edit client') : __('Add client') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ $editingClientId ? __('Update business and contact details.') : __('Add a business and its person in charge.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            @if ($this->duplicateWarning)
                <x-ui.callout color="amber" :heading="__('Possible duplicate client')">
                    {{ $this->duplicateWarning }}
                </x-ui.callout>
            @endif

            <div class="space-y-3">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Business') }}</h3>
                <x-ui.input
                    name="name"
                    wire:model.live.debounce.300ms="name"
                    :label="__('Business name')"
                    :placeholder="__('e.g. Kestrel Coffee')"
                    required
                    autofocus
                />
                <x-ui.input name="address" wire:model="address" :label="__('Address')" :placeholder="__('Jl. Kemang Raya No. 12, Jakarta')" />
            </div>

            <div class="space-y-3 border-t border-border-subtle pt-4">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Person in charge') }}</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input name="contactName" wire:model="contactName" :label="__('Name')" :placeholder="__('e.g. Avery Chen')" class="sm:col-span-2" />
                    <x-ui.input
                        name="email"
                        wire:model.live.debounce.300ms="email"
                        :label="__('Email')"
                        :hint="__('Payment reminders are sent here.')"
                        placeholder="avery@kestrel.test"
                        type="email"
                    />
                    <x-ui.input name="phone" wire:model="phone" :label="__('Phone')" placeholder="+62 812 3456 7890" type="tel" />
                </div>
            </div>

            <div class="space-y-4 border-t border-border-subtle pt-4">
                <x-ui.textarea name="notes" wire:model="notes" :label="__('Internal notes')" :placeholder="__('Context only visible to your team...')" rows="3" />
                <x-ui.switch wire:model="remindersEnabled" :label="__('Allow email reminders')" :description="__('Send payment reminders to this client when workspace client reminders are enabled.')" />
            </div>
        </div>

        <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.button variant="ghost" icon="xmark" wire:click="$set('showClientModal', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="primary" icon="floppy-disk" type="submit">{{ $editingClientId ? __('Save changes') : __('Save client') }}</x-ui.button>
        </div>
    </form>
</x-ui.modal>
