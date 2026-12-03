<?php

use App\Actions\CancelPurchase;
use App\Actions\DeletePurchase;
use App\Actions\EndPurchase;
use App\Actions\MarkChargePaid;
use App\Actions\MarkChargeUnpaid;
use App\Actions\PausePurchase;
use App\Actions\ResumePurchase;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\ChargeGenerator;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Purchase details')] class extends Component
{
    public Purchase $purchase;

    public bool $showEditModal = false;

    public string $title = '';

    public string $description = '';

    public string $amount = '0.00';

    public string $frequency = 'monthly';

    public string $anchorDate = '';

    public string $endDate = '';

    public string $dueDate = '';

    public ?string $editingInvoiceChargeId = null;

    public string $invoiceNumberInput = '';

    public string $deadline = '';

    public string $internalNotes = '';

    public bool $clientRemindersEnabled = true;

    public function mount(Purchase $purchase): void
    {
        Gate::authorize('view', $purchase);
        $this->purchase = $purchase->load(['client', 'catalogItem']);
        $this->fillFormFromPurchase();
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function charges(): Collection
    {
        return $this->purchase->charges()
            ->with('paidBy')
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function activities(): Collection
    {
        return $this->purchase->activities()
            ->with('actor')
            ->latest('created_at')
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, EmailLog>
     */
    #[Computed]
    public function emailLogs(): Collection
    {
        return $this->purchase->emailLogs()
            ->latest('email_logs.created_at')
            ->limit(50)
            ->get();
    }

    #[Computed]
    public function hasCharges(): bool
    {
        return $this->purchase->charges()->exists();
    }

    #[Computed]
    public function hasPaidCharges(): bool
    {
        return $this->purchase->charges()->whereNotNull('paid_at')->exists();
    }

    /**
     * @return array{label: string, color: string}
     */
    #[Computed]
    public function paymentState(): array
    {
        $today = $this->workspace()->today()->toDateString();
        $charges = $this->charges;

        if ($charges->isEmpty()) {
            return ['label' => __('No charges yet'), 'color' => 'zinc'];
        }

        $unpaid = $charges->filter(fn (Charge $charge): bool => $charge->paid_at === null && $charge->voided_at === null);

        if ($unpaid->contains(fn (Charge $charge): bool => $charge->due_date->toDateString() < $today)) {
            return ['label' => __('Overdue'), 'color' => 'red'];
        }

        if ($unpaid->isNotEmpty()) {
            return ['label' => __('Unpaid'), 'color' => 'amber'];
        }

        if ($charges->contains(fn (Charge $charge): bool => $charge->paid_at !== null)) {
            return ['label' => __('Paid'), 'color' => 'green'];
        }

        return ['label' => __('Voided'), 'color' => 'zinc'];
    }

    public function markPaid(string $chargeId, MarkChargePaid $action): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Charge marked as received.'));
    }

    public function markUnpaid(string $chargeId, MarkChargeUnpaid $action): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    public function startEditingInvoiceNumber(string $chargeId): void
    {
        Gate::authorize('update', $this->purchase);

        $charge = $this->purchase->charges()->findOrFail($chargeId);
        if ($charge->voided_at !== null) {
            throw ValidationException::withMessages([
                'invoiceNumberInput' => __('Voided charges cannot have an invoice number.'),
            ]);
        }

        $this->resetValidation('invoiceNumberInput');
        $this->editingInvoiceChargeId = $charge->id;
        $this->invoiceNumberInput = $charge->invoice_number ?? '';
    }

    public function cancelEditingInvoiceNumber(): void
    {
        $this->editingInvoiceChargeId = null;
        $this->invoiceNumberInput = '';
        $this->resetValidation('invoiceNumberInput');
    }

    public function saveInvoiceNumber(ActivityLogger $activityLogger): void
    {
        Gate::authorize('update', $this->purchase);

        if ($this->editingInvoiceChargeId === null) {
            return;
        }

        $charge = $this->purchase->charges()->findOrFail($this->editingInvoiceChargeId);
        if ($charge->voided_at !== null) {
            throw ValidationException::withMessages([
                'invoiceNumberInput' => __('Voided charges cannot have an invoice number.'),
            ]);
        }

        $this->invoiceNumberInput = trim($this->invoiceNumberInput);

        $validated = $this->validate([
            'invoiceNumberInput' => ['nullable', 'string', 'max:50'],
        ]);

        $new = trim((string) ($validated['invoiceNumberInput'] ?? ''));
        $newValue = $new === '' ? null : $new;
        $oldValue = $charge->invoice_number;

        if ($newValue !== $oldValue) {
            $charge->update(['invoice_number' => $newValue]);

            $actor = Auth::user();
            $activityLogger->log(
                workspace: $this->workspace(),
                subject: $this->purchase,
                event: 'charge.invoice_number_set',
                actor: $actor instanceof User ? $actor : null,
                properties: [
                    'charge_id' => $charge->id,
                    'old_invoice_number' => $oldValue,
                    'new_invoice_number' => $newValue,
                ],
            );
        }

        $this->editingInvoiceChargeId = null;
        $this->invoiceNumberInput = '';
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Invoice number updated.'));
    }

    public function updateWorkStatus(string $status, ActivityLogger $activityLogger): void
    {
        Gate::authorize('update', $this->purchase);

        if ($this->purchase->type !== 'one_time') {
            throw ValidationException::withMessages([
                'workStatus' => __('Recurring purchases do not have a work status.'),
            ]);
        }

        if (! in_array($status, ['not_started', 'in_progress', 'completed'], true)) {
            return;
        }

        $previous = $this->purchase->work_status;
        if ($previous === $status) {
            return;
        }

        $this->purchase->forceFill(['work_status' => $status])->save();

        $actor = Auth::user();
        $activityLogger->log(
            workspace: $this->workspace(),
            subject: $this->purchase,
            event: 'purchase.work_status_changed',
            actor: $actor instanceof User ? $actor : null,
            properties: [
                'from' => $previous,
                'to' => $status,
            ],
        );

        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Work status updated.'));
    }

    public function toggleReminders(ActivityLogger $activityLogger): void
    {
        Gate::authorize('update', $this->purchase);

        $next = ! $this->purchase->client_reminders_enabled;
        $this->purchase->forceFill(['client_reminders_enabled' => $next])->save();

        $actor = Auth::user();
        $activityLogger->log(
            workspace: $this->workspace(),
            subject: $this->purchase,
            event: 'purchase.reminders_toggled',
            actor: $actor instanceof User ? $actor : null,
            properties: ['enabled' => $next],
        );

        $this->refreshPurchase();
        $this->dispatch('notify', message: $next ? __('Client reminders enabled.') : __('Client reminders muted for this purchase.'));
    }

    public function openEditModal(): void
    {
        Gate::authorize('update', $this->purchase);
        $this->resetValidation();
        $this->fillFormFromPurchase();
        $this->showEditModal = true;
    }

    public function saveEdit(ActivityLogger $activityLogger, ChargeGenerator $generator): void
    {
        Gate::authorize('update', $this->purchase);
        $workspace = $this->workspace();
        $oneTimeLocked = $this->purchase->type === 'one_time' && $this->hasPaidCharges;

        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'deadline' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date'],
            'internalNotes' => ['nullable', 'string', 'max:5000'],
            'clientRemindersEnabled' => ['boolean'],
        ];

        if (! $oneTimeLocked) {
            $rules['amount'] = ['required', 'numeric', 'min:0'];
        }

        if ($this->purchase->type === 'one_time' && ! $oneTimeLocked) {
            $rules['dueDate'] = ['required', 'date'];
        }

        if ($this->purchase->type === 'recurring' && ! $this->hasCharges) {
            $rules['frequency'] = ['required', Rule::in(['monthly', 'yearly'])];
            $rules['anchorDate'] = ['required', 'date'];
        }

        $validated = $this->validate($rules);

        $actor = Auth::user();
        $actorUser = $actor instanceof User ? $actor : null;

        DB::transaction(function () use ($validated, $workspace, $oneTimeLocked, $activityLogger, $generator, $actorUser): void {
            $oldAmountMinor = $this->purchase->amount_minor;
            $newAmountMinor = $oneTimeLocked
                ? $oldAmountMinor
                : Currency::toMinor((string) $validated['amount'], $this->purchase->currency);

            $updates = [
                'title' => trim($validated['title']),
                'description' => $validated['description'] !== '' ? trim((string) $validated['description']) : null,
                'amount_minor' => $newAmountMinor,
                'deadline' => $validated['deadline'] !== '' ? $validated['deadline'] : null,
                'end_date' => $this->purchase->type === 'recurring' && $validated['endDate'] !== '' ? $validated['endDate'] : null,
                'internal_notes' => $validated['internalNotes'] !== '' ? trim((string) $validated['internalNotes']) : null,
                'client_reminders_enabled' => (bool) $validated['clientRemindersEnabled'],
            ];

            if ($this->purchase->type === 'recurring' && ! $this->hasCharges) {
                $updates['frequency'] = $validated['frequency'];
                $updates['anchor_date'] = $validated['anchorDate'];
            }

            $this->purchase->forceFill($updates)->save();

            if ($this->purchase->type === 'one_time' && ! $oneTimeLocked) {
                $this->purchase->charges()
                    ->whereNull('paid_at')
                    ->whereNull('voided_at')
                    ->update([
                        'amount_minor' => $newAmountMinor,
                        'due_date' => $validated['dueDate'],
                    ]);
            }

            if ($this->purchase->type === 'recurring') {
                if ($newAmountMinor !== $oldAmountMinor) {
                    $this->purchase->charges()
                        ->whereNull('paid_at')
                        ->whereNull('voided_at')
                        ->whereDate('due_date', '>=', $workspace->today()->toDateString())
                        ->update(['amount_minor' => $newAmountMinor]);
                }

                if ($updates['end_date'] !== null) {
                    $afterEndDate = CarbonImmutable::parse($updates['end_date'], $workspace->timezone)
                        ->addDay()
                        ->max($workspace->today());
                    $generator->voidForecasts($this->purchase, $afterEndDate, $actorUser);
                }

                if ($this->purchase->status === 'active') {
                    $generator->generateForPurchase($this->purchase, actor: $actorUser);
                }
            }

            $activityLogger->log(
                workspace: $workspace,
                subject: $this->purchase,
                event: 'purchase.updated',
                actor: $actorUser,
                properties: [
                    'title' => $this->purchase->title,
                    'old_amount_minor' => $oldAmountMinor,
                    'new_amount_minor' => $newAmountMinor,
                ],
            );
        });

        $this->showEditModal = false;
        $this->refreshPurchase();
        $this->dispatch('notify', message: __('Purchase updated.'));
    }

    public function pause(PausePurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase paused.'));
    }

    public function resume(ResumePurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase resumed.'));
    }

    public function cancel(CancelPurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase cancelled.'));
    }

    public function end(EndPurchase $action): void
    {
        Gate::authorize('update', $this->purchase);

        $actor = Auth::user();
        $action->handle($this->purchase, $actor instanceof User ? $actor : null);
        $this->refreshPurchase();

        $this->dispatch('notify', message: __('Purchase ended.'));
    }

    public function deletePurchase(DeletePurchase $action): void
    {
        Gate::authorize('delete', $this->purchase);

        try {
            $action->handle($this->purchase);
        } catch (ValidationException $exception) {
            $message = $exception->validator->errors()->first('delete') ?: __('Unable to delete purchase.');
            $this->addError('delete', $message);

            return;
        }

        session()->flash('notify', __('Purchase deleted.'));
        $this->redirectRoute('purchases.index', navigate: true);
    }

    private function fillFormFromPurchase(): void
    {
        $this->title = $this->purchase->title;
        $this->description = $this->purchase->description ?? '';
        $this->amount = Currency::fromMinor($this->purchase->amount_minor, $this->purchase->currency);
        $this->frequency = $this->purchase->frequency ?? 'monthly';
        $this->anchorDate = $this->purchase->anchor_date?->toDateString() ?? $this->workspace()->today()->toDateString();
        $this->endDate = $this->purchase->end_date?->toDateString() ?? '';
        $firstCharge = $this->purchase->charges()->orderBy('sequence')->first();
        $this->dueDate = $firstCharge !== null
            ? CarbonImmutable::parse($firstCharge->due_date)->toDateString()
            : $this->workspace()->today()->toDateString();
        $this->deadline = $this->purchase->deadline?->toDateString() ?? '';
        $this->internalNotes = $this->purchase->internal_notes ?? '';
        $this->clientRemindersEnabled = $this->purchase->client_reminders_enabled;
    }

    private function refreshPurchase(): void
    {
        $this->purchase->refresh()->load(['client', 'catalogItem']);
        unset($this->charges, $this->activities, $this->emailLogs, $this->hasCharges, $this->hasPaidCharges, $this->paymentState);
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6 lg:p-10">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-2">
            <a href="{{ route('purchases.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-zinc-600 transition-colors duration-150 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white">
                <x-ui.icon name="arrow-left" />
                <span>{{ __('Back to purchases') }}</span>
            </a>

            <div class="flex flex-wrap items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ $purchase->title }}</x-ui.heading>
                <x-ui.badge :color="$purchase->type === 'recurring' ? 'blue' : 'zinc'">
                    {{ $purchase->type === 'recurring' ? ucfirst($purchase->frequency ?? 'recurring') : __('One-time') }}
                </x-ui.badge>
                @php
                    $lifecycleColor = match ($purchase->status) {
                        'active' => 'green',
                        'paused' => 'amber',
                        'cancelled' => 'red',
                        default => 'zinc',
                    };
                    $workColor = match ($purchase->work_status) {
                        'completed' => 'green',
                        'in_progress' => 'blue',
                        default => 'zinc',
                    };
                    $workLabel = match ($purchase->work_status) {
                        'completed' => __('Work done'),
                        'in_progress' => __('In progress'),
                        default => __('Not started'),
                    };
                @endphp
                <x-ui.badge :color="$lifecycleColor">{{ ucfirst($purchase->status) }}</x-ui.badge>
                <x-ui.badge :color="$workColor">{{ $workLabel }}</x-ui.badge>
                <x-ui.badge :color="$this->paymentState['color']">{{ $this->paymentState['label'] }}</x-ui.badge>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-zinc-600 dark:text-zinc-400">
                <span>
                    {{ __('Client:') }}
                    <a href="{{ route('clients.show', $purchase->client) }}" wire:navigate class="font-medium text-zinc-950 hover:underline dark:text-white">
                        {{ $purchase->client->name }}
                    </a>
                </span>
                <span class="font-mono font-medium text-zinc-950 dark:text-white">
                    {{ Currency::format($purchase->amount_minor, $purchase->currency) }}
                </span>
                @if ($purchase->deadline)
                    <span>{{ __('Deadline:') }} {{ $purchase->deadline->format('M j, Y') }}</span>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outline" icon="pencil" wire:click="openEditModal">{{ __('Edit') }}</x-ui.button>

            @if ($purchase->type === 'recurring' && $purchase->status === 'active')
                <x-ui.button
                    variant="outline"
                    icon="pause"
                    :data-confirm="\Illuminate\Support\Js::from([
                        'title' => __('Pause purchase'),
                        'message' => __('Pause :title? Upcoming unpaid payments will be removed, and no new ones are created until you resume.', ['title' => $purchase->title]),
                        'confirmLabel' => __('Pause'),
                        'variant' => 'primary',
                        'componentId' => $this->getId(),
                        'method' => 'pause',
                    ])"
                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                >{{ __('Pause') }}</x-ui.button>
            @elseif ($purchase->type === 'recurring' && $purchase->status === 'paused')
                <x-ui.button
                    variant="primary"
                    icon="play"
                    :data-confirm="\Illuminate\Support\Js::from([
                        'title' => __('Resume purchase'),
                        'message' => __('Resume :title? Future payments will start generating again from today.', ['title' => $purchase->title]),
                        'confirmLabel' => __('Resume'),
                        'variant' => 'primary',
                        'componentId' => $this->getId(),
                        'method' => 'resume',
                    ])"
                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                >{{ __('Resume') }}</x-ui.button>
            @endif

            @if (in_array($purchase->status, ['active', 'paused'], true))
                <x-ui.button
                    variant="outline"
                    icon="circle-check"
                    :data-confirm="\Illuminate\Support\Js::from([
                        'title' => __('End purchase'),
                        'message' => __('Mark :title as ended? Existing unpaid charges remain due, and no future charges will be generated.', ['title' => $purchase->title]),
                        'confirmLabel' => __('End purchase'),
                        'variant' => 'primary',
                        'componentId' => $this->getId(),
                        'method' => 'end',
                    ])"
                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                >{{ __('End') }}</x-ui.button>

                <x-ui.button
                    variant="outline"
                    icon="x-mark"
                    :data-confirm="\Illuminate\Support\Js::from([
                        'title' => __('Cancel purchase'),
                        'message' => __('Cancel :title? Any future unpaid charges will be voided.', ['title' => $purchase->title]),
                        'confirmLabel' => __('Cancel purchase'),
                        'variant' => 'danger',
                        'componentId' => $this->getId(),
                        'method' => 'cancel',
                    ])"
                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                >{{ __('Cancel') }}</x-ui.button>
            @endif

            @if (! $this->hasPaidCharges)
                <x-ui.button
                    variant="ghost"
                    icon="trash"
                    :data-confirm="\Illuminate\Support\Js::from([
                        'title' => __('Delete purchase'),
                        'message' => __('Permanently delete :title and its unpaid charges? This cannot be undone.', ['title' => $purchase->title]),
                        'confirmLabel' => __('Delete'),
                        'variant' => 'danger',
                        'componentId' => $this->getId(),
                        'method' => 'deletePurchase',
                    ])"
                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                >{{ __('Delete') }}</x-ui.button>
            @endif
        </div>
    </div>

    @error('delete')
        <x-ui.callout color="red" :heading="__('Cannot delete purchase')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            {{-- Charges table --}}
            <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                    <div>
                        <x-ui.heading size="lg">{{ __('Charges') }}</x-ui.heading>
                        <x-ui.text class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Mark payments as received when the client pays.') }}
                        </x-ui.text>
                    </div>
                </div>

                @if ($this->charges->isEmpty())
                    <div class="p-6">
                        <x-ui.text class="text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('No charges have been generated for this purchase yet.') }}
                        </x-ui.text>
                    </div>
                @else
                    @php $today = $this->workspace()->today()->toDateString(); @endphp
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-800">
                            <thead>
                                <tr class="text-left text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                                    <th class="px-5 py-3">{{ __('Due date') }}</th>
                                    <th class="px-5 py-3">{{ __('Period') }}</th>
                                    <th class="px-5 py-3">{{ __('Invoice no.') }}</th>
                                    <th class="px-5 py-3">{{ __('Amount') }}</th>
                                    <th class="px-5 py-3">{{ __('Status') }}</th>
                                    <th class="px-5 py-3 text-right">{{ __('Action') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                @foreach ($this->charges as $charge)
                                    @php
                                        $isPaid = $charge->paid_at !== null;
                                        $isVoided = $charge->voided_at !== null;
                                        $isOverdue = ! $isPaid && ! $isVoided && $charge->due_date->toDateString() < $today;
                                    @endphp
                                    <tr wire:key="charge-{{ $charge->id }}">
                                        <td class="px-5 py-3.5 text-sm font-medium text-zinc-950 dark:text-white">
                                            {{ $charge->due_date->format('M j, Y') }}
                                        </td>
                                        <td class="px-5 py-3.5 text-xs text-zinc-500 dark:text-zinc-400">
                                            @if ($charge->period_start && $charge->period_end)
                                                {{ $charge->period_start->format('M j') }} – {{ $charge->period_end->format('M j, Y') }}
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-xs">
                                            @if ($editingInvoiceChargeId === $charge->id)
                                                <form wire:submit="saveInvoiceNumber" class="flex items-center gap-1.5">
                                                    <input
                                                        type="text"
                                                        wire:model="invoiceNumberInput"
                                                        maxlength="50"
                                                        placeholder="2026-014"
                                                        aria-label="{{ __('Invoice number') }}"
                                                        class="w-28 rounded-md border border-zinc-300 bg-white px-2 py-1 text-xs text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white"
                                                    />
                                                    <x-ui.button size="sm" type="submit" variant="primary">{{ __('Save') }}</x-ui.button>
                                                    <x-ui.button size="sm" type="button" variant="ghost" wire:click="cancelEditingInvoiceNumber">{{ __('Cancel') }}</x-ui.button>
                                                </form>
                                                @error('invoiceNumberInput')
                                                    <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                                                @enderror
                                            @elseif ($isVoided)
                                                <span class="text-zinc-400">{{ $charge->invoice_number ? __('Invoice #:number', ['number' => $charge->invoice_number]) : '—' }}</span>
                                            @else
                                                <button
                                                    type="button"
                                                    wire:click="startEditingInvoiceNumber('{{ $charge->id }}')"
                                                    class="inline-flex items-center gap-1.5 text-zinc-700 hover:text-indigo-600 dark:text-zinc-300 dark:hover:text-indigo-400"
                                                >
                                                    <span>{{ $charge->invoice_number ? __('Invoice #:number', ['number' => $charge->invoice_number]) : __('Add invoice no.') }}</span>
                                                </button>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 font-mono text-sm text-zinc-950 dark:text-white">
                                            {{ Currency::format($charge->amount_minor, $charge->currency) }}
                                        </td>
                                        <td class="px-5 py-3.5">
                                            @if ($isPaid)
                                                <x-ui.badge color="green">{{ __('Paid') }}</x-ui.badge>
                                                <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                    {{ $charge->paid_at->format('M j, Y') }}
                                                    @if ($charge->paidBy)
                                                        · {{ $charge->paidBy->name }}
                                                    @endif
                                                </div>
                                            @elseif ($isVoided)
                                                <x-ui.badge color="zinc">{{ __('Voided') }}</x-ui.badge>
                                            @elseif ($isOverdue)
                                                <x-ui.badge color="red">{{ __('Overdue') }}</x-ui.badge>
                                            @else
                                                <x-ui.badge color="amber">{{ __('Unpaid') }}</x-ui.badge>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            @if ($isPaid)
                                                <x-ui.button
                                                    size="sm"
                                                    variant="ghost"
                                                    :data-confirm="\Illuminate\Support\Js::from([
                                                        'title' => __('Mark payment unpaid'),
                                                        'message' => __('Mark this payment as unpaid? It will become open again and may trigger overdue reminders if past due.'),
                                                        'confirmLabel' => __('Mark unpaid'),
                                                        'variant' => 'danger',
                                                        'componentId' => $this->getId(),
                                                        'method' => 'markUnpaid',
                                                        'params' => [$charge->id],
                                                    ])"
                                                    x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                                                >
                                                    {{ __('Undo') }}
                                                </x-ui.button>
                                            @elseif (! $isVoided)
                                                <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                                    {{ __('Mark received') }}
                                                </x-ui.button>
                                            @else
                                                <span class="text-xs text-zinc-400">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Activity log --}}
            <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.heading size="lg">{{ __('Activity') }}</x-ui.heading>

                @if ($this->activities->isEmpty())
                    <x-ui.text class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No activity recorded yet.') }}</x-ui.text>
                @else
                    <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->activities as $activity)
                            <li wire:key="activity-{{ $activity->id }}" class="flex items-start justify-between gap-4 py-2.5 text-sm">
                                <div>
                                    <span class="font-medium text-zinc-950 dark:text-white">
                                        {{ str_replace(['.', '_'], ' ', ucfirst($activity->event)) }}
                                    </span>
                                    <span class="text-zinc-500 dark:text-zinc-400">
                                        · {{ $activity->actor?->name ?? __('System') }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $activity->created_at?->diffForHumans() }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Emails sent --}}
            <section class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.heading size="lg">{{ __('Emails sent') }}</x-ui.heading>

                @if ($this->emailLogs->isEmpty())
                    <x-ui.text class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No reminder emails have been sent for this purchase yet.') }}</x-ui.text>
                @else
                    <ul class="mt-4 divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->emailLogs as $log)
                            <li wire:key="email-log-{{ $log->id }}" class="flex items-center justify-between gap-4 py-2.5 text-sm">
                                <div>
                                    <div class="font-medium text-zinc-950 dark:text-white">{{ $log->subject }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $log->to_email }} · {{ ucfirst($log->status) }}</div>
                                </div>
                                <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ ($log->sent_at ?? $log->created_at)?->format('M j, Y') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        {{-- Right column: work status, reminder toggle, details --}}
        <div class="flex flex-col gap-6">
            @if ($purchase->type === 'one_time')
                <section class="flex flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                    <x-ui.heading size="lg">{{ __('Work status') }}</x-ui.heading>
                    <div class="grid grid-cols-1 gap-2">
                        @foreach ([
                            'not_started' => __('Not started'),
                            'in_progress' => __('In progress'),
                            'completed' => __('Done'),
                        ] as $value => $label)
                            <button
                                type="button"
                                @if ($purchase->work_status !== $value)
                                    x-on:click="$dispatch('confirm-action', @js([
                                        'title' => __('Change work status'),
                                        'message' => __('Change work status to :status?', ['status' => $label]),
                                        'confirmLabel' => __('Update status'),
                                        'variant' => 'primary',
                                        'componentId' => $this->getId(),
                                        'method' => 'updateWorkStatus',
                                        'params' => [$value],
                                    ]))"
                                @endif
                                @class([
                                    'flex items-center justify-between rounded-lg border px-3 py-2 text-sm font-medium transition-colors',
                                    'border-zinc-950 bg-zinc-950 text-white dark:border-white dark:bg-white dark:text-zinc-950' => $purchase->work_status === $value,
                                    'border-zinc-200 text-zinc-700 hover:bg-zinc-50 dark:border-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-900' => $purchase->work_status !== $value,
                                ])
                            >
                                <span>{{ $label }}</span>
                                @if ($purchase->work_status === $value)
                                    <x-ui.icon name="check" />
                                @endif
                            </button>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="flex flex-col gap-3 rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <x-ui.heading size="lg">{{ __('Reminders') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $purchase->client_reminders_enabled ? __('Automatic payment reminders are on.') : __('Muted for this purchase.') }}
                        </x-ui.text>
                    </div>
                    <x-ui.button size="sm" variant="outline" wire:click="toggleReminders">
                        {{ $purchase->client_reminders_enabled ? __('Mute') : __('Enable') }}
                    </x-ui.button>
                </div>
            </section>

            <section class="flex flex-col gap-3 rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.heading size="lg">{{ __('Details') }}</x-ui.heading>
                <dl class="flex flex-col gap-2.5 text-sm">
                    @if ($purchase->description)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Description') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-zinc-950 dark:text-white">{{ $purchase->description }}</dd>
                        </div>
                    @endif

                    @if ($purchase->type === 'recurring')
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Anchor date') }}</dt>
                            <dd class="mt-0.5 text-zinc-950 dark:text-white">{{ $purchase->anchor_date?->format('M j, Y') ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('End date') }}</dt>
                            <dd class="mt-0.5 text-zinc-950 dark:text-white">{{ $purchase->end_date?->format('M j, Y') ?? __('Ongoing') }}</dd>
                        </div>
                    @endif

                    @if ($purchase->catalogItem)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Catalog item') }}</dt>
                            <dd class="mt-0.5 text-zinc-950 dark:text-white">{{ $purchase->catalogItem->name }}</dd>
                        </div>
                    @endif

                    @if ($purchase->internal_notes)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Internal notes') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $purchase->internal_notes }}</dd>
                        </div>
                    @endif
                </dl>
            </section>
        </div>
    </div>

    <x-ui.modal wire:model="showEditModal" :flush="true" class="max-w-xl">
        <form wire:submit="saveEdit" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ __('Edit purchase') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Update purchase details and schedule settings.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <x-ui.input name="title" wire:model="title" :label="__('Title')" type="text" required />

                @php $oneTimeLocked = $purchase->type === 'one_time' && $this->hasPaidCharges; @endphp

                <div>
                    <x-ui.input name="amount" wire:model="amount" :label="__('Amount') . ' (' . $purchase->currency . ')'" type="number" :step="Currency::step($purchase->currency)" min="0" :disabled="$oneTimeLocked" required />
                    @if ($purchase->type === 'recurring')
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Changes apply to upcoming unpaid payments. Past payments keep their amount.') }}
                        </p>
                    @elseif ($oneTimeLocked)
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ __('Amount and due date are locked because payment has been received.') }}
                        </p>
                    @endif
                </div>

                @if ($purchase->type === 'one_time')
                    <x-ui.input name="dueDate" wire:model="dueDate" :label="__('Payment due date')" type="date" :disabled="$oneTimeLocked" required />
                @endif

                @if ($purchase->type === 'recurring')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-ui.select name="frequency" wire:model="frequency" :label="__('Frequency')" :disabled="$this->hasCharges">
                                <option value="monthly">{{ __('Monthly') }}</option>
                                <option value="yearly">{{ __('Yearly') }}</option>
                            </x-ui.select>
                            @if ($this->hasCharges)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cannot change after charges exist.') }}</p>
                            @endif
                        </div>

                        <div>
                            <x-ui.input name="anchorDate" wire:model="anchorDate" :label="__('Anchor date')" type="date" :disabled="$this->hasCharges" />
                            @if ($this->hasCharges)
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cannot change after charges exist.') }}</p>
                            @endif
                        </div>
                    </div>

                    <x-ui.input name="endDate" wire:model="endDate" :label="__('End date (optional)')" type="date" />
                @endif

                <x-ui.input name="deadline" wire:model="deadline" :label="__('Deadline (optional)')" type="date" />

                <x-ui.textarea name="description" wire:model="description" :label="__('Description')" rows="2" />

                <x-ui.textarea name="internalNotes" wire:model="internalNotes" :label="__('Internal notes')" rows="2" />

                <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <input type="checkbox" wire:model="clientRemindersEnabled" class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900 dark:border-zinc-700 dark:bg-zinc-900" />
                    <span>{{ __('Send automatic client payment reminders') }}</span>
                </label>
            </div>

            <div class="flex shrink-0 items-center justify-end gap-2 border-t border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.button type="button" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="primary">{{ __('Save changes') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.confirm-modal />
</div>
