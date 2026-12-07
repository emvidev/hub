<?php

use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use App\Services\InvoiceNumberAllocator;
use App\Services\PlanEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Invoice settings')] class extends Component
{
    public bool $enabled = false;

    public string $template = InvoiceSettings::TEMPLATE_PAYMENT_FIRST;

    public string $prefix = 'INV-';

    public string $numberFormat = InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ;

    public int $sequencePadding = 4;

    public string $sequenceReset = InvoiceSettings::RESET_YEARLY;

    public int $nextSequence = 1;

    public string $businessName = '';

    public string $businessAddress = '';

    public string $businessPhone = '';

    public string $registrationNumber = '';

    public string $footerNote = '';

    public bool $showLogo = true;

    public string $paymentInstructions = '';

    public bool $acceptsPaymentLinks = false;

    public bool $showConsentModal = false;

    public bool $consentNoTax = false;

    public bool $consentOfficialInvoice = false;

    public bool $consentResponsible = false;

    public function mount(): void
    {
        $workspace = $this->workspace();
        $settings = InvoiceSettings::forWorkspace($workspace);

        $this->enabled = $settings->enabled;
        $this->template = in_array($settings->template, InvoiceSettings::TEMPLATES, true)
            ? $settings->template
            : InvoiceSettings::TEMPLATE_PAYMENT_FIRST;
        $this->prefix = $settings->prefix;
        $this->numberFormat = $settings->number_format;
        $this->sequencePadding = $settings->sequence_padding;
        $this->sequenceReset = $settings->sequence_reset;
        $this->nextSequence = $settings->next_sequence;
        $this->businessName = $settings->business_name ?? '';
        $this->businessAddress = $settings->business_address ?? '';
        $this->businessPhone = $settings->business_phone ?? '';
        $this->registrationNumber = $settings->registration_number ?? '';
        $this->footerNote = $settings->footer_note ?? '';
        $this->showLogo = $settings->show_logo;
        $this->paymentInstructions = $workspace->payment_instructions ?? '';
        $this->acceptsPaymentLinks = (bool) $workspace->accepts_payment_links;
    }

    public function savePaymentDetails(ActivityLogger $activities): void
    {
        abort_unless($this->canManage(), 403);

        $workspace = $this->workspace();
        $validated = $this->validate([
            'paymentInstructions' => ['nullable', 'string', 'max:1000'],
            'acceptsPaymentLinks' => ['boolean'],
        ]);

        $workspace->update([
            'payment_instructions' => trim((string) ($validated['paymentInstructions'] ?? '')) ?: null,
            'accepts_payment_links' => (bool) ($validated['acceptsPaymentLinks'] ?? false),
        ]);

        $actor = Auth::user();
        $activities->log(
            workspace: $workspace,
            subject: $workspace,
            event: 'invoice_settings.payment_details_updated',
            actor: $actor instanceof User ? $actor : null,
        );

        $this->dispatch('notify', message: __('Payment details updated.'));
    }

    public function removeSavedPaymentLink(ActivityLogger $activities): void
    {
        abort_unless($this->canManage(), 403);

        $workspace = $this->workspace();
        $workspace->update([
            'payment_link' => null,
        ]);

        $actor = Auth::user();
        $activities->log(
            workspace: $workspace,
            subject: $workspace,
            event: 'invoice_settings.saved_payment_link_removed',
            actor: $actor instanceof User ? $actor : null,
        );

        $this->dispatch('notify', message: __('Saved payment link removed.'));
    }

    #[Computed]
    public function savedLegacyPaymentLink(): ?string
    {
        $link = $this->workspace()->payment_link;

        return is_string($link) && trim($link) !== '' ? trim($link) : null;
    }

    #[Computed]
    public function canManage(): bool
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return false;
        }

        $role = $this->workspace()->users()->where('user_id', $user->id)->value('workspace_user.role');

        return in_array($role, ['owner', 'admin'], true);
    }

    #[Computed]
    public function previewNumber(): string
    {
        $workspace = $this->workspace();
        $temp = new InvoiceSettings([
            'prefix' => $this->prefix !== '' ? $this->prefix : 'INV-',
            'number_format' => $this->numberFormat,
            'sequence_padding' => max(3, min(6, $this->sequencePadding)),
            'sequence_reset' => $this->sequenceReset,
            'next_sequence' => max(1, $this->nextSequence),
        ]);

        return app(InvoiceNumberAllocator::class)->previewNext($temp, $workspace, max(1, $this->nextSequence));
    }

    #[Computed]
    public function sampleExamples(): array
    {
        $now = CarbonImmutable::now($this->workspace()->timezone);
        $prefix = $this->prefix !== '' ? $this->prefix : 'INV-';
        $padded = str_pad('1', max(3, min(6, $this->sequencePadding)), '0', STR_PAD_LEFT);

        return [
            InvoiceSettings::FORMAT_PREFIX_SEQ => $prefix.$padded,
            InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ => $prefix.$now->format('Y').'-'.$padded,
            InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ => $prefix.$now->format('Ym').'-'.$padded,
        ];
    }

    public function requestToggleEnabled(): void
    {
        abort_unless($this->canManage(), 403);

        $workspace = $this->workspace();
        $settings = InvoiceSettings::forWorkspace($workspace);

        if ($this->enabled) {
            $settings->update(['enabled' => false]);
            $this->enabled = false;
            $this->dispatch('notify', message: __('Hub invoices turned off.'));

            return;
        }

        $this->consentNoTax = false;
        $this->consentOfficialInvoice = false;
        $this->consentResponsible = false;
        $this->resetValidation(['consentNoTax', 'consentOfficialInvoice', 'consentResponsible']);
        $this->showConsentModal = true;
    }

    public function confirmEnable(ActivityLogger $activities): void
    {
        abort_unless($this->canManage(), 403);

        $this->validate([
            'consentNoTax' => ['accepted'],
            'consentOfficialInvoice' => ['accepted'],
            'consentResponsible' => ['accepted'],
        ], [
            'consentNoTax.accepted' => __('Please confirm all three statements to turn on Hub invoices.'),
            'consentOfficialInvoice.accepted' => __('Please confirm all three statements to turn on Hub invoices.'),
            'consentResponsible.accepted' => __('Please confirm all three statements to turn on Hub invoices.'),
        ]);

        $workspace = $this->workspace();
        $settings = InvoiceSettings::forWorkspace($workspace);
        $actor = Auth::user();

        $settings->update([
            'enabled' => true,
            'consent_accepted_at' => now(),
            'consent_version' => InvoiceSettings::CONSENT_VERSION,
            'consent_accepted_by' => $actor instanceof User ? $actor->id : null,
        ]);

        $this->enabled = true;
        $this->showConsentModal = false;

        $activities->log($workspace, $settings, 'invoice_settings.enabled', $actor instanceof User ? $actor : null);

        $this->dispatch('notify', message: __('Hub invoices turned on.'));
    }

    public function saveSettings(InvoiceNumberAllocator $allocator): void
    {
        abort_unless($this->canManage(), 403);

        $workspace = $this->workspace();
        $settings = InvoiceSettings::forWorkspace($workspace);

        if ($this->enabled && $settings->needsConsent()) {
            $this->consentNoTax = false;
            $this->consentOfficialInvoice = false;
            $this->consentResponsible = false;
            $this->showConsentModal = true;

            return;
        }

        $validated = $this->validate([
            'template' => ['required', 'string', Rule::in(InvoiceSettings::TEMPLATES)],
            'prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/.]+$/'],
            'numberFormat' => ['required', 'string', Rule::in([
                InvoiceSettings::FORMAT_PREFIX_SEQ,
                InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ,
                InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ,
            ])],
            'sequencePadding' => ['required', 'integer', 'min:3', 'max:6'],
            'sequenceReset' => ['required', 'string', Rule::in([
                InvoiceSettings::RESET_NEVER,
                InvoiceSettings::RESET_YEARLY,
                InvoiceSettings::RESET_MONTHLY,
            ])],
            'nextSequence' => ['required', 'integer', 'min:1', 'max:999999'],
            'businessName' => ['nullable', 'string', 'max:255'],
            'businessAddress' => ['nullable', 'string', 'max:1000'],
            'businessPhone' => ['nullable', 'string', 'max:50'],
            'registrationNumber' => ['nullable', 'string', 'max:100'],
            'footerNote' => ['nullable', 'string', 'max:1000'],
            'showLogo' => ['boolean'],
        ]);

        if (! app(PlanEntitlements::class)->allowsStyle($workspace, (string) $validated['template'])) {
            $this->addError('template', __('Classic and Editorial minimal invoice styles require the Pro plan.'));

            return;
        }

        $now = CarbonImmutable::now($workspace->timezone);
        $tempSettings = new InvoiceSettings([
            'prefix' => (string) $validated['prefix'],
            'number_format' => (string) $validated['numberFormat'],
            'sequence_padding' => (int) $validated['sequencePadding'],
            'sequence_reset' => (string) $validated['sequenceReset'],
        ]);

        $period = $allocator->periodKey($tempSettings, $now);
        $candidate = $allocator->format($tempSettings, (int) $validated['nextSequence'], $now);

        $lastInvoiceQuery = Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at');

        if ($period !== null && $validated['sequenceReset'] === InvoiceSettings::RESET_YEARLY) {
            $lastInvoiceQuery->whereYear('issued_on', (int) $now->format('Y'));
        } elseif ($period !== null && $validated['sequenceReset'] === InvoiceSettings::RESET_MONTHLY) {
            $lastInvoiceQuery->whereYear('issued_on', (int) $now->format('Y'))
                ->whereMonth('issued_on', (int) $now->format('m'));
        }

        $lastInvoice = $lastInvoiceQuery->first();

        $collisionExists = Invoice::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('number', $candidate)
            ->exists();

        if ($collisionExists || ($settings->sequence_period === $period && (int) $validated['nextSequence'] < $settings->next_sequence && $lastInvoice !== null)) {
            $lastUsed = $lastInvoice?->number ?? $candidate;
            $this->addError(
                'nextSequence',
                __('Next number cannot repeat an invoice already used in this period (last number used: :last).', ['last' => $lastUsed]),
            );

            return;
        }

        $settings->update([
            'template' => (string) $validated['template'],
            'prefix' => (string) $validated['prefix'],
            'number_format' => (string) $validated['numberFormat'],
            'sequence_padding' => (int) $validated['sequencePadding'],
            'sequence_reset' => (string) $validated['sequenceReset'],
            'next_sequence' => (int) $validated['nextSequence'],
            'sequence_period' => $period,
            'business_name' => ($validated['businessName'] ?? '') !== '' ? (string) $validated['businessName'] : null,
            'business_address' => ($validated['businessAddress'] ?? '') !== '' ? (string) $validated['businessAddress'] : null,
            'business_phone' => ($validated['businessPhone'] ?? '') !== '' ? (string) $validated['businessPhone'] : null,
            'registration_number' => ($validated['registrationNumber'] ?? '') !== '' ? (string) $validated['registrationNumber'] : null,
            'footer_note' => ($validated['footerNote'] ?? '') !== '' ? (string) $validated['footerNote'] : null,
            'show_logo' => (bool) $validated['showLogo'],
        ]);

        $this->dispatch('notify', message: __('Invoice settings saved.'));
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Invoices')" :subheading="__('Let Hub generate and attach simple PDF invoices (no VAT or tax) for your payments.')">
        <div class="space-y-6">
            @if (! $this->canManage)
                <x-ui.callout color="amber" :heading="__('Read-only access')">
                    {{ __('Only workspace owners and admins can change invoice settings.') }}
                </x-ui.callout>
            @endif

            <form wire:submit="savePaymentDetails" class="space-y-4 rounded-xl border border-border-subtle p-4">
                <div>
                    <x-ui.heading size="md">{{ __('How clients pay you') }}</x-ui.heading>
                    <x-ui.text size="xs" class="mt-0.5">{{ __('Shown on your invoices and in payment reminders.') }}</x-ui.text>
                </div>

                @if ($enabled && trim($paymentInstructions) === '' && ! $acceptsPaymentLinks)
                    <x-ui.callout color="amber" :heading="__('No payment details yet')">
                        {{ __("Your invoices will say 'Contact :business for payment details'. Add bank details or turn on payment links.", ['business' => $businessName !== '' ? $businessName : $this->workspace()->name]) }}
                    </x-ui.callout>
                @endif

                <x-ui.textarea
                    name="paymentInstructions"
                    wire:model="paymentInstructions"
                    :label="__('Bank details')"
                    placeholder="BCA 123 456 7890 a.n. Your Business Name"
                    rows="3"
                    :disabled="! $this->canManage"
                />

                <x-ui.switch
                    name="acceptsPaymentLinks"
                    wire:model="acceptsPaymentLinks"
                    :label="__('I also accept payment links')"
                    :description="__('You\'ll paste the link for each invoice when you send it.')"
                    :disabled="! $this->canManage"
                />

                @if ($this->savedLegacyPaymentLink !== null)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border-subtle bg-surface-subtle/60 px-3 py-2 text-xs text-ink-muted">
                        <p class="min-w-0 break-all">
                            {{ __('Saved link from before: :link. Used only for older payments.', ['link' => $this->savedLegacyPaymentLink]) }}
                        </p>
                        @if ($this->canManage)
                            <x-ui.button type="button" size="xs" variant="ghost" wire:click="removeSavedPaymentLink">
                                {{ __('Remove') }}
                            </x-ui.button>
                        @endif
                    </div>
                @endif

                @if ($this->canManage)
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save payment details') }}</x-ui.button>
                    </div>
                @endif
            </form>

            <div class="flex flex-col gap-4 rounded-xl border border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="flex items-center gap-2.5">
                        <p class="text-sm font-medium text-ink">{{ __('Hub invoices') }}</p>
                        <x-ui.status-pill :status="$enabled ? 'received' : 'neutral'" :label="$enabled ? __('On') : __('Off')" />
                    </div>
                    <x-ui.text size="xs">
                        {{ __('When turned on, Hub automatically creates and attaches a PDF invoice to the first payment email.') }}
                    </x-ui.text>
                </div>

                @if ($this->canManage)
                    <x-ui.button
                        type="button"
                        :variant="$enabled ? 'outline' : 'primary'"
                        class="shrink-0"
                        wire:click="requestToggleEnabled"
                    >
                        {{ $enabled ? __('Turn off invoices') : __('Turn on invoices') }}
                    </x-ui.button>
                @endif
            </div>

            <form wire:submit="saveSettings" class="space-y-6">
                <div class="space-y-4 border-t border-border-subtle pt-6">
                    <div>
                        <x-ui.heading size="md">{{ __('Invoice style') }}</x-ui.heading>
                        <x-ui.text size="xs" class="mt-0.5">{{ __('Choose the layout used when Hub generates new invoices.') }}</x-ui.text>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ([
                            \App\Models\InvoiceSettings::TEMPLATE_CLASSIC => [
                                'name' => __('Classic letterhead'),
                                'description' => __('Business details up top, a clear "How to pay" box.'),
                            ],
                            \App\Models\InvoiceSettings::TEMPLATE_PAYMENT_FIRST => [
                                'name' => __('Payment first'),
                                'description' => __('Amount, due date and how to pay, at a glance.'),
                            ],
                            \App\Models\InvoiceSettings::TEMPLATE_MINIMAL => [
                                'name' => __('Editorial minimal'),
                                'description' => __('Calm black and white, payment details at the foot.'),
                            ],
                        ] as $styleKey => $style)
                            @php($selected = $template === $styleKey)
                            <button
                                type="button"
                                wire:click="$set('template', '{{ $styleKey }}')"
                                @disabled(! $this->canManage)
                                aria-pressed="{{ $selected ? 'true' : 'false' }}"
                                @class([
                                    'flex flex-col gap-2.5 rounded-xl border p-3 text-left transition-all duration-150 disabled:cursor-not-allowed disabled:opacity-75',
                                    'border-accent bg-accent/5 ring-2 ring-accent/20' => $selected,
                                    'border-border-subtle bg-surface hover:border-ink-muted/50' => ! $selected,
                                ])
                            >
                                <img
                                    src="{{ asset('images/invoice-styles/' . $styleKey . '.png') }}"
                                    alt="{{ $style['name'] }}"
                                    class="aspect-[210/297] w-full rounded-lg border border-border-subtle bg-white object-contain"
                                />
                                <div class="space-y-0.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-semibold text-ink">{{ $style['name'] }}</span>
                                        <div class="flex items-center gap-1.5">
                                            @if ($styleKey !== \App\Models\InvoiceSettings::TEMPLATE_PAYMENT_FIRST && ! $this->workspace()->isPro())
                                                <span class="inline-flex items-center rounded-full bg-accent/10 px-2 py-0.5 text-[10px] font-semibold text-accent">{{ __('Pro') }}</span>
                                            @endif
                                            @if ($selected)
                                                <x-ui.icon name="check" class="text-xs text-accent" />
                                            @endif
                                        </div>
                                    </div>
                                    <p class="text-xs leading-relaxed text-ink-muted">{{ $style['description'] }}</p>
                                </div>
                            </button>
                        @endforeach
                    </div>
                    @error('template')
                        <x-ui.callout color="amber" :heading="__('Pro plan required')">
                            {{ $message }}
                            <a href="{{ route('settings.plan') }}" wire:navigate class="ml-1 font-medium underline">{{ __('Upgrade to Pro') }}</a>
                        </x-ui.callout>
                    @enderror
                </div>

                <div class="space-y-5 border-t border-border-subtle pt-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <x-ui.heading size="md">{{ __('Numbering') }}</x-ui.heading>
                            <x-ui.text size="xs" class="mt-0.5">{{ __('Choose how Hub formats and resets invoice numbers.') }}</x-ui.text>
                        </div>
                        <div class="inline-flex w-fit items-center gap-2 rounded-xl border border-border-subtle bg-surface-subtle px-3 py-1.5 text-xs">
                            <span class="text-ink-muted">{{ __('Next number:') }}</span>
                            <span class="font-semibold tabular-nums text-ink">{{ $this->previewNumber }}</span>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input
                            name="prefix"
                            wire:model.live="prefix"
                            :label="__('Prefix')"
                            placeholder="INV-"
                            maxlength="20"
                            :disabled="! $this->canManage"
                            required
                        />

                        <x-ui.select
                            name="numberFormat"
                            wire:model.live="numberFormat"
                            :label="__('Format')"
                            :disabled="! $this->canManage"
                        >
                            <option value="{{ \App\Models\InvoiceSettings::FORMAT_PREFIX_SEQ }}">
                                {{ __('Prefix + number') }} ({{ $this->sampleExamples[\App\Models\InvoiceSettings::FORMAT_PREFIX_SEQ] }})
                            </option>
                            <option value="{{ \App\Models\InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ }}">
                                {{ __('Prefix + year + number') }} ({{ $this->sampleExamples[\App\Models\InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ] }})
                            </option>
                            <option value="{{ \App\Models\InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ }}">
                                {{ __('Prefix + year & month + number') }} ({{ $this->sampleExamples[\App\Models\InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ] }})
                            </option>
                        </x-ui.select>

                        <x-ui.select
                            name="sequencePadding"
                            wire:model.live="sequencePadding"
                            :label="__('Digits')"
                            :disabled="! $this->canManage"
                        >
                            @foreach ([3, 4, 5, 6] as $digits)
                                <option value="{{ $digits }}">{{ trans_choice(':count digit|:count digits', $digits, ['count' => $digits]) }}</option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.select
                            name="sequenceReset"
                            wire:model.live="sequenceReset"
                            :label="__('Restart numbering')"
                            :disabled="! $this->canManage"
                        >
                            <option value="{{ \App\Models\InvoiceSettings::RESET_NEVER }}">{{ __('Never') }}</option>
                            <option value="{{ \App\Models\InvoiceSettings::RESET_YEARLY }}">{{ __('Every year') }}</option>
                            <option value="{{ \App\Models\InvoiceSettings::RESET_MONTHLY }}">{{ __('Every month') }}</option>
                        </x-ui.select>

                        <x-ui.input
                            name="nextSequence"
                            wire:model.live="nextSequence"
                            type="number"
                            min="1"
                            max="999999"
                            :label="__('Next number')"
                            placeholder="1"
                            :disabled="! $this->canManage"
                            required
                        />
                    </div>
                </div>

                <div class="space-y-5 border-t border-border-subtle pt-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <x-ui.heading size="md">{{ __('On your invoice') }}</x-ui.heading>
                            <x-ui.text size="xs" class="mt-0.5">{{ __('Details printed on your generated PDFs.') }}</x-ui.text>
                        </div>
                        <x-ui.button variant="outline" size="sm" icon="eye" class="w-fit" :href="route('settings.invoices.sample', ['template' => $template])" target="_blank">
                            {{ __('Preview invoice') }}
                        </x-ui.button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input
                            name="businessName"
                            wire:model="businessName"
                            :label="__('Business name')"
                            :placeholder="$this->workspace()->name"
                            :disabled="! $this->canManage"
                        />

                        <x-ui.input
                            name="businessPhone"
                            wire:model="businessPhone"
                            :label="__('Phone (optional)')"
                            placeholder="+62 812-0000-0000"
                            :disabled="! $this->canManage"
                        />
                    </div>

                    <x-ui.textarea
                        name="businessAddress"
                        wire:model="businessAddress"
                        :label="__('Business address (optional)')"
                        :placeholder="__('Street, city, postal code...')"
                        rows="2"
                        :disabled="! $this->canManage"
                    />

                    <x-ui.input
                        name="registrationNumber"
                        wire:model="registrationNumber"
                        :label="__('Business registration no. (optional)')"
                        :placeholder="__('e.g. NIB 1234567890')"
                        :disabled="! $this->canManage"
                    />

                    <x-ui.textarea
                        name="footerNote"
                        wire:model="footerNote"
                        :label="__('Footer note (optional)')"
                        :placeholder="__('Thank you for your business.')"
                        rows="2"
                        :disabled="! $this->canManage"
                    />

                    <x-ui.switch
                        name="showLogo"
                        wire:model="showLogo"
                        :label="__('Show logo')"
                        :description="__('Include your workspace logo at the top of generated invoices.')"
                        :disabled="! $this->canManage"
                    />
                </div>

                @if ($this->canManage)
                    <div class="flex justify-end border-t border-border-subtle pt-5">
                        <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save changes') }}</x-ui.button>
                    </div>
                @endif
            </form>
        </div>

        <x-ui.modal wire:model="showConsentModal" :flush="true" class="max-w-lg">
            <form wire:submit="confirmEnable" class="flex min-h-0 flex-1 flex-col">
                <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                    <x-ui.heading size="lg">{{ __('Turn on Hub invoices') }}</x-ui.heading>
                    <x-ui.text class="mt-0.5 text-xs text-ink-muted">
                        {{ __('Please confirm how Hub invoices work before turning them on.') }}
                    </x-ui.text>
                </div>

                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                    <x-ui.checkbox
                        name="consentNoTax"
                        wire:model="consentNoTax"
                        :label="__('Invoices made by Hub don\'t include VAT or any tax, and are not tax invoices (such as Faktur Pajak).')"
                    />
                    <x-ui.checkbox
                        name="consentOfficialInvoice"
                        wire:model="consentOfficialInvoice"
                        :label="__('If my business must issue a taxed or official invoice for a payment, I\'ll attach that invoice myself instead.')"
                    />
                    <x-ui.checkbox
                        name="consentResponsible"
                        wire:model="consentResponsible"
                        :label="__('I\'m responsible for the details and numbering on my invoices.')"
                    />
                </div>

                <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                    <x-ui.button type="button" variant="ghost" wire:click="$set('showConsentModal', false)">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="check">{{ __('Turn on invoices') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    </x-pages::settings.layout>
</section>
