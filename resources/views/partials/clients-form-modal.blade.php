<x-ui.modal wire:model="showClientModal" :flush="true" class="md:w-[34rem]">
    <form wire:submit="saveClient" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <x-ui.heading size="lg">{{ $editingClientId ? __('Edit client') : __('Add client') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ $editingClientId ? __('Update contact details and internal notes.') : __('Add a person or business you work with.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            @if ($this->duplicateWarning)
                <x-ui.callout color="amber" :heading="__('Possible duplicate client')">
                    {{ $this->duplicateWarning }}
                </x-ui.callout>
            @endif

            <div class="inline-flex w-fit rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="radiogroup">
                @foreach ([\App\Models\Client::TYPE_BUSINESS => __('Business'), \App\Models\Client::TYPE_INDIVIDUAL => __('Individual')] as $typeKey => $typeLabel)
                    <button
                        type="button"
                        wire:click="$set('clientType', '{{ $typeKey }}')"
                        @class([
                            'rounded-md px-4 py-1.5 text-xs font-medium transition-colors duration-150',
                            'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $clientType === $typeKey,
                            'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $clientType !== $typeKey,
                        ])
                    >{{ $typeLabel }}</button>
                @endforeach
            </div>

            @if ($clientType === \App\Models\Client::TYPE_BUSINESS)
                <div class="space-y-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Business') }}</h3>
                    <x-ui.input
                        name="name"
                        wire:model.live.debounce.300ms="name"
                        :label="__('Business name')"
                        :hint="__('The name your client is known by')"
                        required
                        autofocus
                    />
                    <x-ui.input name="address" wire:model="address" :label="__('Business address')" />
                </div>

                <div class="space-y-3 border-t border-border-subtle pt-4">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{{ __('Person in charge') }}</h3>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-ui.input name="contactName" wire:model="contactName" :label="__('Name')" />
                        <x-ui.input name="contactRole" wire:model="contactRole" :label="__('Role')" :placeholder="__('e.g. Finance')" />
                        <x-ui.input
                            name="email"
                            wire:model.live.debounce.300ms="email"
                            :label="__('Email')"
                            :hint="__('Payment reminders are sent here.')"
                            type="email"
                        />
                        <x-ui.input name="phone" wire:model="phone" :label="__('Phone')" type="tel" />
                    </div>
                </div>

                <div class="border-t border-border-subtle pt-4">
                    <button
                        type="button"
                        wire:click="$toggle('showLegalSection')"
                        class="flex w-full items-center justify-between text-left text-xs font-semibold uppercase tracking-wide text-ink-muted hover:text-ink"
                    >
                        <span>{{ __('Legal entity & billing') }} <span class="font-normal normal-case">({{ __('Optional') }})</span></span>
                        <x-ui.icon name="chevron-down" class="text-[11px] transition-transform {{ $showLegalSection ? 'rotate-180' : '' }}" />
                    </button>

                    @if ($showLegalSection)
                        <div class="mt-3 space-y-3">
                            <x-ui.input name="legalName" wire:model="legalName" :label="__('Legal name')" placeholder="e.g. PT Maju Jaya Sejahtera" />
                            <x-ui.input name="taxId" wire:model="taxId" :label="__('Tax ID (NPWP)')" maxlength="32" />
                            <x-ui.checkbox wire:model.live="billingSameAsBusiness" :label="__('Billing address same as business address')" />
                            @if (! $billingSameAsBusiness)
                                <x-ui.input name="billingAddress" wire:model="billingAddress" :label="__('Billing address')" />
                            @endif
                        </div>
                    @endif
                </div>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input name="name" wire:model.live.debounce.300ms="name" :label="__('Full name')" required autofocus class="sm:col-span-2" />
                    <x-ui.input
                        name="email"
                        wire:model.live.debounce.300ms="email"
                        :label="__('Email')"
                        :hint="__('Payment reminders are sent here.')"
                        type="email"
                    />
                    <x-ui.input name="phone" wire:model="phone" :label="__('Phone')" type="tel" />
                    <x-ui.input name="address" wire:model="address" :label="__('Address')" class="sm:col-span-2" />
                </div>
            @endif

            <div class="space-y-4 border-t border-border-subtle pt-4">
                <x-ui.textarea name="notes" wire:model="notes" :label="__('Internal notes')" rows="3" />
                <x-ui.switch wire:model="remindersEnabled" :label="__('Allow email reminders')" :description="__('Send payment reminders to this client when workspace client reminders are enabled.')" />
            </div>
        </div>

        <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.button variant="ghost" icon="xmark" wire:click="$set('showClientModal', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="primary" icon="floppy-disk" type="submit">{{ $editingClientId ? __('Save changes') : __('Save client') }}</x-ui.button>
        </div>
    </form>
</x-ui.modal>
