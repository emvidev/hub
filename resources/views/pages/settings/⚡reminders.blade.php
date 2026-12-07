<?php

use App\Mail\ClientPaymentReminderMail;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\ActionRateLimiter;
use App\Support\Currency;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Reminder settings')] class extends Component
{
    public bool $digestEnabled = true;

    public bool $invoiceRemindersEnabled = false;

    public bool $clientRemindersEnabled = false;

    public string $previewType = 'client_due_soon';

    public function mount(): void
    {
        $workspace = $this->workspace();
        $this->digestEnabled = $workspace->digest_enabled;
        $this->invoiceRemindersEnabled = $workspace->invoice_reminders_enabled;
        $this->clientRemindersEnabled = $workspace->client_reminders_enabled;
    }

    public function saveSettings(): void
    {
        $workspace = $this->workspace();

        $validated = $this->validate([
            'digestEnabled' => ['boolean'],
            'invoiceRemindersEnabled' => ['boolean'],
            'clientRemindersEnabled' => ['boolean'],
        ]);

        if ((bool) $validated['clientRemindersEnabled'] && blank($workspace->contact_email)) {
            $this->addError('clientRemindersEnabled', __('Please set a contact email in Workspace settings before turning on client reminders.'));

            return;
        }

        $updates = [
            'digest_enabled' => (bool) $validated['digestEnabled'],
            'invoice_reminders_enabled' => (bool) $validated['digestEnabled']
                ? (bool) $validated['invoiceRemindersEnabled']
                : $workspace->invoice_reminders_enabled,
            'client_reminders_enabled' => (bool) $validated['clientRemindersEnabled'],
        ];

        if ($this->clientRemindersEnabled && ! $workspace->client_reminders_enabled) {
            $updates['client_reminders_enabled_at'] = now();
        }

        $workspace->update($updates);
        unset($this->previewHtml);

        $this->dispatch('notify', message: __('Reminder settings updated.'));
    }

    public function sendTestEmail(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $retryAfter = ActionRateLimiter::hitOrFail('test-reminder', $user->id, 5);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('testEmail', trans_choice('Too many test emails sent. Please try again in :count minute.|Too many test emails sent. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        Mail::to($user->email)->send($this->sampleMailable($this->previewType));

        $this->dispatch('notify', message: __('Test email sent to :email.', ['email' => $user->email]));
    }

    #[Computed]
    public function previewHtml(): string
    {
        return $this->sampleMailable($this->previewType)->render();
    }

    private function sampleMailable(string $type): ClientPaymentReminderMail
    {
        $workspace = $this->workspace();
        $today = $workspace->today();

        [$stage, $dueDate, $daysOverdue, $isSecondOverdue] = match ($type) {
            'client_due_soon' => ['d-3', $today->addDays(3), 0, false],
            'client_due_today' => ['d0', $today, 0, false],
            'client_overdue_second' => ['o10', $today->subDays(10), 10, true],
            default => ['o3', $today->subDays(3), 3, false],
        };

        $reminderType = str_starts_with($type, 'client_overdue') ? 'client_overdue' : $type;

        return new ClientPaymentReminderMail(
            workspace: $workspace,
            reminderType: $reminderType,
            clientName: 'Avery Chen',
            purchaseTitle: 'Monthly Retainer',
            formattedAmount: Currency::format(125000, $workspace->currency),
            dueDate: $dueDate,
            stage: $stage,
            daysOverdue: $daysOverdue,
            isSecondOverdue: $isSecondOverdue,
            periodFormatted: $dueDate->isoFormat('MMM D').' – '.$dueDate->addMonth()->subDay()->isoFormat('MMM D, YYYY'),
        );
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout>
        <div class="flex flex-col divide-y divide-zinc-200 dark:divide-zinc-800">
            <form wire:submit="saveSettings" class="flex flex-col gap-5 p-6">
                <div>
                    <x-ui.heading size="lg">{{ __('Email reminders') }}</x-ui.heading>
                    <x-ui.text class="mt-1">{{ __('Control daily summaries for yourself and automatic payment reminders for clients.') }}</x-ui.text>
                </div>

                <label class="flex items-start gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                    <input type="checkbox" wire:model.live="digestEnabled" class="mt-1 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 dark:border-zinc-700 dark:bg-zinc-900" />
                    <div>
                        <div class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Daily owner digest at 08:00') }}</div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Receive one morning email summarizing overdue payments, upcoming due dates, deadlines, bounced emails, and any failed client emails. Skipped when nothing needs attention.') }}
                        </p>
                    </div>
                </label>

                <label @class([
                    'flex items-start gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800',
                    'opacity-60' => ! $digestEnabled,
                ])>
                    <input type="checkbox" wire:model="invoiceRemindersEnabled" @disabled(! $digestEnabled) class="mt-1 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 disabled:cursor-not-allowed dark:border-zinc-700 dark:bg-zinc-900" />
                    <div>
                        <div class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Remind me to send invoices.') }}</div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __("Each morning, list payments due in the next 7 days that don't have an invoice number yet.") }}
                        </p>
                        @if (! $digestEnabled)
                            <p class="mt-1 text-xs font-medium text-amber-600 dark:text-amber-400">
                                {{ __('Needs the daily summary email.') }}
                            </p>
                        @endif
                    </div>
                </label>

                <label class="flex items-start gap-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
                    <input type="checkbox" wire:model="clientRemindersEnabled" class="mt-1 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 dark:border-zinc-700 dark:bg-zinc-900" />
                    <div>
                        <div class="text-sm font-medium text-zinc-950 dark:text-white">{{ __('Automatic client payment reminders') }}</div>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('When enabled, clients with a valid email receive gentle reminders on the due date, and 3 and 10 days after if still unpaid. Subscription payments also get a heads-up 3 days before; one-off payments (deposit, balance or full payment) start on the due date. Turning this on only applies to payments due from today onward.') }}
                        </p>
                    </div>
                </label>

                @error('clientRemindersEnabled')
                    <x-ui.callout color="amber" :heading="__('Contact email required')">
                        {{ $message }}
                    </x-ui.callout>
                @enderror

                <div class="space-y-4 border-t border-zinc-200 pt-5 dark:border-zinc-800">
                    <div>
                        <x-ui.heading size="md">{{ __('How clients pay you') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5">{{ __('Shown inside client reminder emails so clients can pay right away.') }}</x-ui.text>
                    </div>

                    @php
                        $summaryWorkspace = $this->workspace();
                        $summaryParts = [];
                        if (is_string($summaryWorkspace->payment_instructions) && trim($summaryWorkspace->payment_instructions) !== '') {
                            $summaryParts[] = \Illuminate\Support\Str::limit(trim($summaryWorkspace->payment_instructions), 60);
                        }
                        if (is_string($summaryWorkspace->payment_link) && trim($summaryWorkspace->payment_link) !== '') {
                            $summaryParts[] = __('payment link');
                        }
                    @endphp
                    <div class="rounded-xl border border-border-subtle bg-surface-subtle/60 px-3.5 py-2.5 text-xs text-ink-muted">
                        <span>{{ $summaryParts !== [] ? implode(' · ', $summaryParts) : __('No payment details yet.') }}</span>
                        <a href="{{ route('settings.invoices') }}" wire:navigate class="ml-1.5 font-medium text-ink underline underline-offset-4">
                            {{ __('Edit in Settings → Invoices') }}
                        </a>
                    </div>
                </div>

                <div class="flex justify-end">
                    <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save reminder settings') }}</x-ui.button>
                </div>
            </form>

            <div class="flex flex-col gap-4 p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <x-ui.heading size="lg">{{ __('Client email preview') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5">{{ __('Preview how client reminders look using sample data, or send yourself a test.') }}</x-ui.text>
                    </div>
                    <x-ui.button type="button" variant="outline" icon="paper-plane" wire:click="sendTestEmail">
                        {{ __('Send a test to me') }}
                    </x-ui.button>
                </div>

                @error('testEmail')
                    <x-ui.callout color="amber" :heading="__('Rate limit reached')">
                        {{ $message }}
                    </x-ui.callout>
                @enderror

                <div class="flex gap-1 overflow-x-auto rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Preview email stage') }}">
                    @foreach ([
                        'client_due_soon' => __('3 days before (subscriptions)'),
                        'client_due_today' => __('Due today'),
                        'client_overdue' => __('First overdue'),
                        'client_overdue_second' => __('Second overdue'),
                    ] as $typeKey => $typeLabel)
                        <button
                            type="button"
                            wire:click="$set('previewType', '{{ $typeKey }}')"
                            @class([
                                'shrink-0 rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                                'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $previewType === $typeKey,
                                'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $previewType !== $typeKey,
                            ])
                        >{{ $typeLabel }}</button>
                    @endforeach
                </div>

                <div class="overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 dark:border-zinc-800 dark:bg-zinc-950">
                    <iframe
                        title="{{ __('Client email preview') }}"
                        srcdoc="{{ $this->previewHtml }}"
                        class="h-[540px] w-full border-0"
                    ></iframe>
                </div>
            </div>
        </div>
    </x-pages::settings.layout>
</section>
