<?php

use App\Actions\MarkChargePaid;
use App\Actions\MarkChargeUnpaid;
use App\Actions\ToggleArchive;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Client details')] class extends Component
{
    public Client $client;

    public function mount(Client $client): void
    {
        Gate::authorize('view', $client);
        $this->client = $client;
    }

    public function toggleArchive(ToggleArchive $toggleArchive): void
    {
        Gate::authorize('update', $this->client);

        $result = $toggleArchive->handle($this->client, $this->workspace());
        $this->client->refresh();

        $this->dispatch('notify', message: $result === 'restored' ? __('Client restored.') : __('Client archived.'));
    }

    public function markPaid(string $chargeId, MarkChargePaid $action): void
    {
        Gate::authorize('update', $this->client);

        $charge = $this->client->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        unset($this->totals, $this->charges, $this->purchases);

        $this->dispatch('notify', message: __('Payment marked as received.'));
    }

    public function markUnpaid(string $chargeId, MarkChargeUnpaid $action): void
    {
        Gate::authorize('update', $this->client);

        $charge = $this->client->charges()->findOrFail($chargeId);
        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $action->handle($charge, $actor);
        unset($this->totals, $this->charges, $this->purchases);

        $this->dispatch('notify', message: __('Payment undone.'));
    }

    /**
     * @return Collection<int, Purchase>
     */
    #[Computed]
    public function purchases(): Collection
    {
        return $this->client->purchases()
            ->latest('id')
            ->get();
    }

    /**
     * @return Collection<int, Charge>
     */
    #[Computed]
    public function charges(): Collection
    {
        return $this->client->charges()
            ->with('purchase')
            ->orderByDesc('charges.due_date')
            ->orderByDesc('charges.id')
            ->get();
    }

    /**
     * @return array{outstanding_minor: int, overdue_minor: int, currency: string}
     */
    #[Computed]
    public function totals(): array
    {
        $workspace = $this->workspace();
        $today = $workspace->today()->toDateString();

        $outstanding = (int) $this->client->charges()
            ->outstanding($workspace)
            ->sum('charges.amount_minor');

        $overdue = (int) $this->client->charges()
            ->overdue($workspace)
            ->sum('charges.amount_minor');

        return [
            'outstanding_minor' => $outstanding,
            'overdue_minor' => $overdue,
            'currency' => $workspace->currency,
        ];
    }

    #[On('invoice-number-updated')]
    public function refreshFromInvoiceEditor(): void
    {
        unset($this->charges, $this->totals);
    }

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8" x-data="{ actionsOpen: false }">
    <div class="hidden lg:block">
        <a href="{{ route('clients.index') }}" wire:navigate class="inline-flex w-fit items-center gap-2 text-sm font-medium text-ink-muted transition-colors duration-150 hover:text-ink">
            <x-ui.icon name="arrow-left" />
            <span>{{ __('Back to clients') }}</span>
        </a>
    </div>

    <x-ui.card>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <x-ui.heading size="xl" level="1">{{ $client->name }}</x-ui.heading>
                    <x-ui.status-pill status="neutral" :label="$client->isBusiness() ? __('Business') : __('Individual')" />
                    <x-ui.status-pill :status="$client->archived_at === null ? 'received' : 'neutral'" :label="$client->archived_at === null ? __('Active') : __('Archived')" />
                </div>
                @if ($client->secondaryLabel())
                    <x-ui.text>{{ $client->secondaryLabel() }}</x-ui.text>
                @endif
            </div>

            <div class="flex min-w-0 flex-wrap items-center gap-2">
                <x-ui.button variant="primary" icon="plus" x-on:click="$dispatch('open-create-purchase')">{{ __('New purchase for this client') }}</x-ui.button>

                <button
                    type="button"
                    x-ref="actionsTrigger"
                    x-on:click="actionsOpen = true"
                    aria-label="{{ __('More actions') }}"
                    class="flex size-11 items-center justify-center rounded-xl border border-border-subtle bg-surface text-ink hover:bg-surface-subtle md:hidden"
                >
                    <x-ui.icon name="ellipsis" />
                </button>

                <div class="hidden md:block">
                    <x-ui.button
                        variant="outline"
                        icon="archive"
                        :data-confirm="\Illuminate\Support\Js::from([
                            'title' => $client->archived_at === null ? __('Archive client') : __('Restore client'),
                            'message' => $client->archived_at === null ? __('Archive :name? They will be hidden from pickers and will not receive reminders.', ['name' => $client->name]) : __('Restore :name to active clients?', ['name' => $client->name]),
                            'confirmLabel' => $client->archived_at === null ? __('Archive') : __('Restore'),
                            'variant' => $client->archived_at === null ? 'danger' : 'primary',
                            'componentId' => $this->getId(),
                            'method' => 'toggleArchive',
                        ])"
                        x-on:click="$dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                    >{{ $client->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>
                </div>
            </div>
        </div>
    </x-ui.card>

    {{-- Mobile secondary actions bottom sheet --}}
    <div
        x-cloak
        x-show="actionsOpen"
        x-trap.noscroll.inert="actionsOpen"
        x-on:keydown.escape.window="if (actionsOpen) { actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus()) }"
        class="fixed inset-0 z-50 flex items-end justify-center md:hidden"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('Client actions') }}"
    >
        <button type="button" class="absolute inset-0 bg-black/60" aria-label="{{ __('Close menu') }}" x-on:click="actionsOpen = false; $nextTick(() => $refs.actionsTrigger?.focus())"></button>
        <div class="relative z-10 w-full rounded-t-sheet border-t border-border-subtle bg-surface px-4 pt-3 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-sheet">
            <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700" aria-hidden="true"></div>
            <button
                type="button"
                :data-confirm="\Illuminate\Support\Js::from([
                    'title' => $client->archived_at === null ? __('Archive client') : __('Restore client'),
                    'message' => $client->archived_at === null ? __('Archive :name? They will be hidden from pickers and will not receive reminders.', ['name' => $client->name]) : __('Restore :name to active clients?', ['name' => $client->name]),
                    'confirmLabel' => $client->archived_at === null ? __('Archive') : __('Restore'),
                    'variant' => $client->archived_at === null ? 'danger' : 'primary',
                    'componentId' => $this->getId(),
                    'method' => 'toggleArchive',
                ])"
                x-on:click="actionsOpen = false; $dispatch('confirm-action', JSON.parse($el.dataset.confirm))"
                class="flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink hover:bg-surface-subtle"
            >
                <x-ui.icon name="archive" class="w-4 text-center text-ink-muted" />
                <span>{{ $client->archived_at === null ? __('Archive') : __('Restore') }}</span>
            </button>
        </div>
    </div>

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
            <x-ui.upgrade-contact :workspace="$this->workspace()" class="ml-1" />
        </x-ui.callout>
    @enderror

    @if ($client->email_bounced_at !== null)
        <x-ui.callout color="red" :heading="__('Email bounced')">
            {{ __('Reminders to this client are paused because their email bounced. Update the email address to resume them.') }}
        </x-ui.callout>
    @endif

    <section class="grid grid-cols-2 gap-3 sm:gap-4">
        <x-ui.kpi
            :label="__('Outstanding (not yet received)')"
            :amount-minor="$this->totals['outstanding_minor']"
            :currency="$this->totals['currency']"
        />
        <x-ui.kpi
            :label="__('Overdue')"
            :amount-minor="$this->totals['overdue_minor']"
            :currency="$this->totals['currency']"
            :tone="$this->totals['overdue_minor'] > 0 ? 'overdue' : 'default'"
        />
    </section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <div class="min-w-0 space-y-6 lg:col-span-4">
            @if ($client->isBusiness())
                <x-ui.card>
                    <x-ui.heading size="lg">{{ __('Business') }}</x-ui.heading>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Business name') }}</dt>
                            <dd class="mt-1 text-ink">{{ $client->name }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Business address') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-ink">{{ $client->address ?: '—' }}</dd>
                        </div>
                    </dl>
                </x-ui.card>

                <x-ui.card>
                    <x-ui.heading size="lg">{{ __('Person in charge') }}</x-ui.heading>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Name') }}</dt>
                            <dd class="mt-1 text-ink">
                                {{ $client->contact_name ?: '—' }}@if ($client->contact_role) <span class="text-ink-muted">· {{ $client->contact_role }}</span>@endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Email') }}</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-2 text-ink">
                                <span>{{ $client->email ?: '—' }}</span>
                                @if ($client->email_bounced_at !== null)
                                    <x-ui.status-pill status="overdue" :label="__('Email bounced')" />
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Phone') }}</dt>
                            <dd class="mt-1 tabular-nums text-ink">{{ $client->phone ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Reminders') }}</dt>
                            <dd class="mt-1 text-ink">{{ $client->reminders_enabled ? __('Enabled') : __('Disabled') }}</dd>
                        </div>
                    </dl>
                </x-ui.card>

                <x-ui.card>
                    <x-ui.heading size="lg">{{ __('Legal entity & billing') }}</x-ui.heading>
                    @if ($client->legal_name || $client->tax_id || $client->billing_address)
                        <dl class="mt-4 space-y-3 text-sm">
                            @if ($client->legal_name)
                                <div>
                                    <dt class="text-xs font-medium text-ink-muted">{{ __('Legal name') }}</dt>
                                    <dd class="mt-1 text-ink">{{ $client->legal_name }}</dd>
                                </div>
                            @endif
                            @if ($client->tax_id)
                                <div>
                                    <dt class="text-xs font-medium text-ink-muted">{{ __('Tax ID (NPWP)') }}</dt>
                                    <dd class="mt-1 tabular-nums text-ink">{{ $client->tax_id }}</dd>
                                </div>
                            @endif
                            <div>
                                <dt class="text-xs font-medium text-ink-muted">{{ __('Billing address') }}</dt>
                                <dd class="mt-1 whitespace-pre-line text-ink">{{ $client->billingAddress() ?: '—' }}</dd>
                            </div>
                        </dl>
                    @else
                        <p class="mt-3 text-sm text-ink-muted">
                            <a href="{{ route('clients.index', ['q' => $client->name]) }}" wire:navigate class="underline decoration-border-subtle underline-offset-4 hover:text-ink">
                                {{ __('Add legal details') }}
                            </a>
                        </p>
                    @endif
                </x-ui.card>
            @else
                <x-ui.card>
                    <x-ui.heading size="lg">{{ __('Contact') }}</x-ui.heading>
                    <dl class="mt-4 space-y-4 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Email') }}</dt>
                            <dd class="mt-1 flex flex-wrap items-center gap-2 text-ink">
                                <span>{{ $client->email ?: '—' }}</span>
                                @if ($client->email_bounced_at !== null)
                                    <x-ui.status-pill status="overdue" :label="__('Email bounced')" />
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Phone') }}</dt>
                            <dd class="mt-1 tabular-nums text-ink">{{ $client->phone ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Address') }}</dt>
                            <dd class="mt-1 whitespace-pre-line text-ink">{{ $client->address ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-ink-muted">{{ __('Reminders') }}</dt>
                            <dd class="mt-1 text-ink">{{ $client->reminders_enabled ? __('Enabled') : __('Disabled') }}</dd>
                        </div>
                    </dl>
                </x-ui.card>
            @endif

            @if ($client->notes)
                <x-ui.card>
                    <x-ui.heading size="lg">{{ __('Internal notes') }}</x-ui.heading>
                    <p class="mt-3 whitespace-pre-line text-sm text-ink-muted">{{ $client->notes }}</p>
                </x-ui.card>
            @endif
        </div>

        <div class="flex min-w-0 flex-col gap-6 lg:col-span-8">
            <x-ui.card :flush="true">
                <div class="flex items-center justify-between gap-4 border-b border-border-subtle px-4 py-3.5 sm:px-5">
                    <x-ui.heading size="lg">{{ __('Purchases') }}</x-ui.heading>
                    <span class="text-xs tabular-nums text-ink-muted">{{ $this->purchases->count() }} {{ __('total') }}</span>
                </div>

                @if ($this->purchases->isEmpty())
                    <div class="p-4 sm:p-5">
                        <x-ui.empty-state
                            icon="file-lines"
                            :title="__('No purchases yet')"
                            :description="__('No purchases yet for this client.')"
                        />
                    </div>
                @else
                    <div class="divide-y divide-border-subtle">
                        @foreach ($this->purchases as $purchase)
                            @php
                                $purchaseStatus = match ($purchase->status) {
                                    'active' => 'received',
                                    'paused' => 'due_today',
                                    'cancelled' => 'overdue',
                                    default => 'neutral',
                                };
                            @endphp
                            <x-ui.list-row
                                wire:key="client-purchase-{{ $purchase->id }}"
                                :title="$purchase->title"
                                :subtitle="$purchase->type === 'recurring' ? ucfirst($purchase->frequency ?? 'recurring') : __('One-time')"
                                :href="route('purchases.show', $purchase)"
                                :amount-minor="$purchase->amount_minor"
                                :currency="$purchase->currency"
                                :status="$purchaseStatus"
                                :status-label="ucfirst($purchase->status)"
                            />
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card :flush="true">
                <div class="border-b border-border-subtle px-4 py-3.5 sm:px-5">
                    <x-ui.heading size="lg">{{ __('Payments history') }}</x-ui.heading>
                </div>

                @if ($this->charges->isEmpty())
                    <div class="p-4 sm:p-5">
                        <x-ui.empty-state
                            icon="calendar"
                            :title="__('No payments recorded')"
                            :description="__('No payments recorded for this client yet.')"
                        />
                    </div>
                @else
                    @php $today = $this->workspace()->today()->toDateString(); @endphp
                    <div class="divide-y divide-border-subtle">
                        @foreach ($this->charges as $charge)
                            @php
                                $isPaid = $charge->paid_at !== null;
                                $isVoided = $charge->voided_at !== null;
                                $isOverdue = ! $isPaid && ! $isVoided && $charge->due_date->toDateString() < $today;
                                $isDueToday = ! $isPaid && ! $isVoided && $charge->due_date->toDateString() === $today;
                                $overdueDays = $isOverdue ? max(1, (int) $charge->due_date->diffInDays($this->workspace()->today())) : 0;
                                $chargeStatus = match (true) {
                                    $isPaid => 'received',
                                    $isVoided => 'neutral',
                                    $isOverdue => 'overdue',
                                    $isDueToday => 'due_today',
                                    default => 'upcoming',
                                };
                                $chargeLabel = match (true) {
                                    $isPaid => __('Received'),
                                    $isVoided => __('Voided'),
                                    $isOverdue => trans_choice(':count day overdue|:count days overdue', $overdueDays, ['count' => $overdueDays]),
                                    $isDueToday => __('Due today'),
                                    default => __('Upcoming'),
                                };
                                $subtitle = __('Due').' '.$charge->due_date->format('M j, Y')
                                    .($isPaid && $charge->paid_at ? ' · '.__('Received').' '.$charge->paid_at->format('M j, Y') : '');
                            @endphp
                            <x-ui.list-row
                                wire:key="client-charge-{{ $charge->id }}"
                                :title="$charge->purchase->title"
                                :subtitle="$subtitle"
                                :href="route('purchases.show', $charge->purchase)"
                                :amount-minor="$charge->amount_minor"
                                :currency="$charge->currency"
                                :status="$chargeStatus"
                                :status-label="$chargeLabel"
                            >
                                <x-slot:actions>
                                    <x-ui.invoice-pill
                                        :charge="$charge"
                                        :invoice-reminders-enabled="$this->workspace()->invoice_reminders_enabled"
                                        :today="$this->workspace()->today()"
                                    />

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
                                        >{{ __('Mark unpaid') }}</x-ui.button>
                                    @elseif (! $isVoided)
                                        <x-ui.button size="sm" variant="primary" wire:click="markPaid('{{ $charge->id }}')">
                                            {{ __('Mark received') }}
                                        </x-ui.button>
                                    @endif
                                </x-slot:actions>
                            </x-ui.list-row>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>
    </div>

    <livewire:pages::purchases.create-form :locked-client-id="$client->id" />
    <livewire:pages::charges.invoice-number-editor />
</div>
