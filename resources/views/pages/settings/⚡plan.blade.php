<?php

use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\DokuClient;
use App\Services\PlanEntitlements;
use App\Support\ActionRateLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Plan')] class extends Component
{
    #[Url(as: 'payment')]
    public ?string $paymentId = null;

    public bool $showCheckoutModal = false;

    public int $selectedMonths = 1;

    public int $pollStartedAt = 0;

    public bool $pollTimedOut = false;

    public function mount(): void
    {
        if ($this->paymentId !== null && $this->paymentId !== '') {
            $payment = $this->returnedPayment();
            if ($payment->status === PlanPayment::STATUS_PENDING) {
                $this->pollStartedAt = now()->timestamp;
            }
        }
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
    public function isPro(): bool
    {
        return $this->workspace()->isPro();
    }

    #[Computed]
    public function dokuConfigured(): bool
    {
        return app(DokuClient::class)->isConfigured();
    }

    #[Computed]
    public function returnedPayment(): ?PlanPayment
    {
        if ($this->paymentId === null || $this->paymentId === '') {
            return null;
        }

        return PlanPayment::query()
            ->where('workspace_id', $this->workspace()->id)
            ->findOrFail($this->paymentId);
    }

    #[Computed]
    public function previewTotalIdr(): int
    {
        $months = in_array($this->selectedMonths, [1, 3, 12], true) ? $this->selectedMonths : 1;

        return $months * (int) config('plans.pro.price_idr', 99000);
    }

    #[Computed]
    public function previewActiveUntil(): string
    {
        $workspace = $this->workspace();
        $months = in_array($this->selectedMonths, [1, 3, 12], true) ? $this->selectedMonths : 1;

        $base = ($workspace->plan === 'pro' && $workspace->plan_expires_at !== null && CarbonImmutable::parse($workspace->plan_expires_at)->isFuture())
            ? CarbonImmutable::parse($workspace->plan_expires_at)
            : CarbonImmutable::now();

        return $base->addMonthsNoOverflow($months)
            ->timezone($workspace->timezone)
            ->format('M j, Y');
    }

    /**
     * @return array{clients: int, catalog_items: int, active_purchases: int, hub_invoices_this_month: int}
     */
    #[Computed]
    public function usage(): array
    {
        $workspace = $this->workspace();
        $entitlements = app(PlanEntitlements::class);

        return [
            'clients' => $entitlements->usage($workspace, 'clients'),
            'catalog_items' => $entitlements->usage($workspace, 'catalog_items'),
            'active_purchases' => $entitlements->usage($workspace, 'active_purchases'),
            'hub_invoices_this_month' => $entitlements->hubInvoicesUsedThisMonth($workspace),
        ];
    }

    public function openCheckoutModal(): void
    {
        abort_unless($this->canManage(), 403);
        abort_unless($this->dokuConfigured(), 404);
        $this->resetValidation();
        $this->showCheckoutModal = true;
    }

    public function pollPayment(): void
    {
        $payment = $this->returnedPayment();
        if (! $payment instanceof PlanPayment || $payment->status !== PlanPayment::STATUS_PENDING) {
            return;
        }

        if ($this->pollStartedAt > 0 && (now()->timestamp - $this->pollStartedAt) >= 120) {
            $this->pollTimedOut = true;
        }
    }

    public function startPayment(DokuClient $doku): void
    {
        abort_unless($this->canManage(), 403);

        if (! $doku->isConfigured()) {
            $this->showCheckoutModal = false;
            $this->addError('payment', __('Online payment is temporarily unavailable. Contact support@emvi.dev.'));

            return;
        }

        $this->validate([
            'selectedMonths' => ['required', 'integer', 'in:1,3,12'],
        ]);

        $workspace = $this->workspace();
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $retryAfter = ActionRateLimiter::hitOrFail('plan-payment', $workspace->id, 10, 3600);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->showCheckoutModal = false;
            $this->addError('payment', trans_choice('Too many payment attempts. Please try again in :count minute.|Too many payment attempts. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $existingPending = PlanPayment::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', PlanPayment::STATUS_PENDING)
            ->where('months', $this->selectedMonths)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->whereNotNull('payment_url')
            ->latest('created_at')
            ->first();

        if ($existingPending instanceof PlanPayment && is_string($existingPending->payment_url) && $existingPending->payment_url !== '') {
            $this->redirect($existingPending->payment_url, navigate: false);

            return;
        }

        $pricePerMonth = (int) config('plans.pro.price_idr', 99000);
        $payment = PlanPayment::create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'workspace_name' => $workspace->name,
            'payer_name' => $user->name,
            'payer_email' => $user->email,
            'order_number' => 'HUBPRO-'.(string) Str::ulid(),
            'months' => $this->selectedMonths,
            'amount_idr' => $this->selectedMonths * $pricePerMonth,
            'status' => PlanPayment::STATUS_PENDING,
            'expires_at' => CarbonImmutable::now()->addMinutes(60),
        ]);

        try {
            $checkout = $doku->createCheckoutPayment($payment, $user);
        } catch (Throwable $e) {
            report($e);
            $payment->update(['status' => PlanPayment::STATUS_FAILED]);
            $this->showCheckoutModal = false;
            $this->addError('payment', __("Couldn't start the payment. Please try again."));

            return;
        }

        $payment->update([
            'payment_url' => $checkout['payment_url'],
            'expires_at' => $checkout['expires_at'],
        ]);

        $this->redirect($checkout['payment_url'], navigate: false);
    }

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Plan')" :subheading="__('See your current plan, monthly usage, and what Pro includes.')">
        <div class="space-y-6">
            @error('payment')
                <x-ui.callout color="amber" :heading="__('Payment unavailable')">
                    {{ $message }}
                </x-ui.callout>
            @enderror

            @if ($this->returnedPayment !== null)
                @php($returned = $this->returnedPayment)
                @if ($returned->status === \App\Models\PlanPayment::STATUS_PAID)
                    @php($proDate = ($returned->pro_until ?? $this->workspace()->plan_expires_at)?->timezone($this->workspace()->timezone)->format('M j, Y'))
                    <x-ui.callout color="blue" :heading="__('Payment confirmed')">
                        {{ __("You're on Pro until :date. Thank you!", ['date' => $proDate ?? '—']) }}
                    </x-ui.callout>
                @elseif ($returned->status === \App\Models\PlanPayment::STATUS_PENDING)
                    <div @if (! $pollTimedOut) wire:poll.3s="pollPayment" @endif>
                        <x-ui.callout color="amber" :heading="__('Confirming payment')">
                            @if ($pollTimedOut)
                                {{ __("We'll email you as soon as it's confirmed.") }}
                            @else
                                {{ __('Waiting for DOKU to confirm your payment…') }}
                            @endif
                        </x-ui.callout>
                    </div>
                @else
                    <x-ui.callout color="red" :heading="__('Payment incomplete')">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <span>{{ __("Payment didn't go through.") }}</span>
                            @if ($this->canManage && $this->dokuConfigured)
                                <x-ui.button type="button" size="sm" variant="secondary" wire:click="openCheckoutModal">
                                    {{ __('Try again') }}
                                </x-ui.button>
                            @endif
                        </div>
                    </x-ui.callout>
                @endif
            @endif

            @if (! $this->dokuConfigured)
                <x-ui.callout color="neutral" :heading="__('Online payment unavailable')">
                    {{ __('Online payment is temporarily unavailable. Contact support@emvi.dev.') }}
                </x-ui.callout>
            @endif

            <div class="flex flex-col gap-4 rounded-xl border border-border-subtle p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="space-y-1">
                    <div class="flex items-center gap-2.5">
                        <p class="text-base font-semibold text-ink">
                            {{ $this->isPro ? __('Pro plan') : __('Free plan') }}
                        </p>
                        <x-ui.status-pill
                            :status="$this->isPro ? 'received' : 'neutral'"
                            :label="$this->isPro ? __('Active') : __('Free')"
                        />
                    </div>
                    @if ($this->isPro && $this->workspace()->plan_expires_at !== null)
                        <x-ui.text size="xs">
                            {{ __('Active until :date', ['date' => $this->workspace()->plan_expires_at->timezone($this->workspace()->timezone)->format('M j, Y')]) }}
                        </x-ui.text>
                    @else
                        <x-ui.text size="xs">
                            {{ __('IDR 99.000 / month for unlimited clients, purchases, Hub invoices, and all invoice styles.') }}
                        </x-ui.text>
                    @endif
                </div>

                @if ($this->canManage && $this->dokuConfigured)
                    <x-ui.button type="button" variant="primary" class="shrink-0" wire:click="openCheckoutModal">
                        {{ $this->isPro ? __('Renew Pro') : __('Upgrade to Pro') }}
                    </x-ui.button>
                @endif
            </div>

            @if (! $this->isPro)
                <div class="space-y-4 border-t border-border-subtle pt-6">
                    <div>
                        <x-ui.heading size="md">{{ __('Current usage') }}</x-ui.heading>
                        <x-ui.text size="xs" class="mt-0.5">{{ __('Free plan limits reset monthly for Hub invoices.') }}</x-ui.text>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ([
                            ['label' => __('Clients'), 'used' => $this->usage['clients'], 'limit' => config('plans.free.clients', 25)],
                            ['label' => __('Catalogue items'), 'used' => $this->usage['catalog_items'], 'limit' => config('plans.free.catalog_items', 25)],
                            ['label' => __('Active purchases'), 'used' => $this->usage['active_purchases'], 'limit' => config('plans.free.active_purchases', 50)],
                            ['label' => __('Hub invoices this month'), 'used' => $this->usage['hub_invoices_this_month'], 'limit' => config('plans.free.hub_invoices_per_month', 10)],
                        ] as $meter)
                            @php($pct = min(100, (int) round(($meter['used'] / max(1, (int) $meter['limit'])) * 100)))
                            <div class="rounded-xl border border-border-subtle p-3.5">
                                <div class="flex items-center justify-between text-sm">
                                    <span class="font-medium text-ink">{{ $meter['label'] }}</span>
                                    <span class="tabular-nums text-ink-muted">{{ $meter['used'] }}/{{ $meter['limit'] }}</span>
                                </div>
                                <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-surface-subtle">
                                    <div @class([
                                        'h-full rounded-full transition-all',
                                        'bg-status-overdue-text' => $meter['used'] >= $meter['limit'],
                                        'bg-accent' => $meter['used'] < $meter['limit'],
                                    ]) style="width: {{ $pct }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="space-y-4 border-t border-border-subtle pt-6">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <x-ui.heading size="md">{{ __('Free vs Pro') }}</x-ui.heading>
                    <span class="text-sm font-semibold text-ink">{{ __('Pro: IDR 99.000 / month') }}</span>
                </div>

                <div class="overflow-x-auto rounded-xl border border-border-subtle">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                            <tr>
                                <th class="px-4 py-3">{{ __('Feature') }}</th>
                                <th class="px-4 py-3">{{ __('Free') }}</th>
                                <th class="px-4 py-3">{{ __('Pro') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-subtle">
                            <tr>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Clients / catalogue items / active purchases') }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-muted">25 / 25 / 50</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Unlimited') }}</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Hub invoices issued per month') }}</td>
                                <td class="px-4 py-3 tabular-nums text-ink-muted">10</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Unlimited') }}</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Invoice styles') }}</td>
                                <td class="px-4 py-3 text-ink-muted">{{ __('Payment first') }}</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('All three') }}</td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('"Sent with Hub" branding') }}</td>
                                <td class="px-4 py-3 text-ink-muted">{{ __('Shown') }}</td>
                                <td class="px-4 py-3 font-medium text-ink">{{ __('Removed') }}</td>
                            </tr>
                            @foreach ([
                                __('WhatsApp reminders'),
                                __('Send from your own email domain'),
                                __('Team members'),
                            ] as $soonFeature)
                                <tr>
                                    <td class="px-4 py-3 font-medium text-ink">{{ $soonFeature }}</td>
                                    <td class="px-4 py-3 text-ink-muted">—</td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex items-center rounded-full bg-surface-subtle px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-ink-muted">{{ __('SOON') }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if ($this->canManage && $this->dokuConfigured)
            <x-ui.modal wire:model="showCheckoutModal" :flush="true" class="max-w-md">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                    <x-ui.heading size="lg">{{ $this->isPro ? __('Renew Pro') : __('Upgrade to Pro') }}</x-ui.heading>
                    <x-ui.text class="mt-0.5 text-xs text-ink-muted">
                        {{ __('IDR 99.000 / month · Pay via bank transfer/VA, QRIS, e-wallets, or cards.') }}
                    </x-ui.text>
                </div>

                <div class="flex-1 space-y-4 px-6 py-5">
                    <div class="space-y-2">
                        <p class="text-xs font-medium text-ink-muted">{{ __('Choose period') }}</p>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach ([
                                1 => __('1 month'),
                                3 => __('3 months'),
                                12 => __('12 months'),
                            ] as $months => $label)
                                <button
                                    type="button"
                                    wire:click="$set('selectedMonths', {{ $months }})"
                                    @class([
                                        'rounded-xl border px-3 py-2.5 text-sm font-medium transition-colors',
                                        'border-ink bg-surface-subtle text-ink ring-1 ring-ink' => $selectedMonths === $months,
                                        'border-border-subtle bg-surface-elevated text-ink-muted hover:border-border-strong hover:text-ink' => $selectedMonths !== $months,
                                    ])
                                >
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-xl border border-border-subtle bg-surface-subtle/60 p-3.5 space-y-1">
                        <p class="text-sm font-semibold text-ink">
                            {{ trans_choice('IDR :amount for :count month|IDR :amount for :count months', $selectedMonths, [
                                'amount' => number_format($this->previewTotalIdr, 0, ',', '.'),
                                'count' => $selectedMonths,
                            ]) }}
                        </p>
                        <p class="text-xs text-ink-muted">
                            {{ __('Pro active until :date', ['date' => $this->previewActiveUntil]) }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                    <x-ui.button type="button" variant="ghost" wire:click="$set('showCheckoutModal', false)">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="button" variant="primary" wire:click="startPayment" wire:loading.attr="disabled">
                        {{ __('Pay with DOKU') }}
                    </x-ui.button>
                </div>
            </div>
        </x-ui.modal>
        @endif
    </x-pages::settings.layout>
</section>
