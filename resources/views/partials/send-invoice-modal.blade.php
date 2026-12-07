@php
    $invoiceClient = $purchase->client;
    $hasValidEmail = is_string($invoiceClient->email) && $invoiceClient->email !== '';
    $isBounced = $invoiceClient->email_bounced_at !== null;
    $isSendBlocked = ! $hasValidEmail || $isBounced;
    $recipientDisplay = collect([$invoiceClient->contact_name, $invoiceClient->email])->filter()->implode(', ');
@endphp
<x-ui.modal wire:model="showSendInvoiceModal" :flush="true" class="md:w-[32rem]">
    <form wire:submit="sendInvoice" class="flex min-h-0 flex-1 flex-col">
        <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
            <x-ui.heading size="lg">{{ $sendInvoiceModalTitle ?: __('Send invoice') }}</x-ui.heading>
            <x-ui.text class="mt-0.5">{{ __('Attach your own invoice PDF. Hub sends it straight to your client and deletes the file.') }}</x-ui.text>
        </div>

        <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            @if ($sendInvoiceLimitNotice)
                <x-ui.callout color="amber" :heading="__('Monthly limit reached')">
                    {{ __("You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices.") }}
                    <a href="{{ route('settings.plan') }}" wire:navigate class="ml-1 font-medium underline">
                        {{ __('Upgrade to Pro') }}
                    </a>
                </x-ui.callout>
            @elseif ($this->invoiceSettings->enabled && empty($sendInvoiceExistingHubNumber) && app(\App\Services\PlanEntitlements::class)->canIssueHubInvoice($this->workspace()))
                <div>
                    <button type="button" wire:click="switchToCreateInvoice" class="text-xs font-medium text-ink underline hover:text-ink-muted">
                        {{ __('No PDF? Let Hub create the invoice') }}
                    </button>
                </div>
            @endif
            @if (! empty($sendInvoiceExistingHubNumber))
                <x-ui.callout color="amber" :heading="__('Existing Hub invoice')">
                    {{ __('Void Hub invoice :number and send yours instead?', ['number' => $sendInvoiceExistingHubNumber]) }}
                </x-ui.callout>
            @endif

            @if ($isSendBlocked)
                <x-ui.callout color="amber" :heading="$isBounced ? __('Email bounced') : __('No email on file')">
                    {{ __('Update the email first.') }}
                    <a href="{{ route('clients.show', $invoiceClient) }}" wire:navigate class="ml-1 font-medium underline">
                        {{ __('Edit client') }}
                    </a>
                </x-ui.callout>
            @else
                <div class="rounded-xl border border-border-subtle bg-surface-subtle/60 px-3.5 py-2.5 text-sm text-ink">
                    <span class="text-ink-muted">{{ __('To:') }}</span>
                    <span class="font-medium">{{ $recipientDisplay }}</span>
                </div>
            @endif

            <div class="grid gap-1.5">
                <label class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('Invoice PDF') }}</label>
                <input
                    type="file"
                    wire:model="invoicePdf"
                    accept="application/pdf,.pdf"
                    @disabled($isSendBlocked)
                    class="block w-full text-sm text-zinc-700 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-zinc-800 hover:file:bg-zinc-200 disabled:opacity-50 dark:text-zinc-300 dark:file:bg-zinc-800 dark:file:text-zinc-200"
                />
                <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('PDF only, max 5 MB.') }}</p>
                @error('invoicePdf') <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
            </div>

            <x-ui.input
                name="sendInvoiceNumber"
                wire:model="sendInvoiceNumber"
                :label="__('Invoice number (optional)')"
                placeholder="INV-2026-014"
                maxlength="50"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
            />

            @include('partials.invoice-payment-method')
        </div>

        <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
            <x-ui.button type="button" variant="ghost" wire:click="$set('showSendInvoiceModal', false)">
                {{ $sendInvoiceAfterDelivery ? __('Not now') : __('Cancel') }}
            </x-ui.button>
            <x-ui.button type="submit" variant="primary" icon="paper-plane" :disabled="$isSendBlocked">
                {{ __('Send invoice') }}
            </x-ui.button>
        </div>
    </form>
</x-ui.modal>
