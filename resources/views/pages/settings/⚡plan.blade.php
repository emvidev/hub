<?php

use App\Mail\UpgradeRequestMail;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use App\Support\ActionRateLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan')] class extends Component
{
    public bool $showConfirmModal = false;

    public bool $upgradeRequested = false;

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
    public function showRenewButton(): bool
    {
        $workspace = $this->workspace();
        if (! $workspace->isPro() || $workspace->plan_expires_at === null) {
            return false;
        }

        $expiryLocal = CarbonImmutable::instance($workspace->plan_expires_at)->timezone($workspace->timezone);

        return $expiryLocal->lte($workspace->today()->addDays(7));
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

    public function openConfirmModal(): void
    {
        abort_unless($this->canManage(), 403);
        $this->resetValidation();
        $this->showConfirmModal = true;
    }

    public function requestUpgrade(ActivityLogger $activities): void
    {
        abort_unless($this->canManage(), 403);

        $workspace = $this->workspace();
        $requester = Auth::user();
        if (! $requester instanceof User) {
            abort(403);
        }

        $retryAfter = ActionRateLimiter::hitOrFail('plan-upgrade', $workspace->id, 3, 86400);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->showConfirmModal = false;
            $this->addError('upgrade', trans_choice('Too many upgrade requests today. Please try again in :count minute.|Too many upgrade requests today. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $usage = $this->usage();
        $adminEmail = (string) config('hub.admin_email');

        if ($adminEmail !== '') {
            Mail::to($adminEmail)->send(new UpgradeRequestMail(
                workspace: $workspace,
                requester: $requester,
                usage: $usage,
                requestedAtDate: $workspace->today()->format('M j, Y'),
            ));
        }

        $activities->log($workspace, $workspace, 'plan.upgrade_requested', $requester, [
            'usage' => $usage,
        ]);

        $this->showConfirmModal = false;
        $this->upgradeRequested = true;
        $this->dispatch('notify', message: __("Thanks! We'll email you payment details within 1 business day."));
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
            @error('upgrade')
                <x-ui.callout color="amber" :heading="__('Daily limit reached')">
                    {{ $message }}
                </x-ui.callout>
            @enderror

            @if ($upgradeRequested)
                <x-ui.callout color="blue" :heading="__('Request received')">
                    {{ __("Thanks! We'll email you payment details within 1 business day.") }}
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

                @if ($this->canManage && (! $this->isPro || $this->showRenewButton))
                    <x-ui.button type="button" variant="primary" class="shrink-0" wire:click="openConfirmModal">
                        {{ $this->isPro ? __('Renew') : __('Request upgrade to Pro') }}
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
                                __('Pay online (DOKU)'),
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

                <p class="text-xs text-ink-muted">
                    {{ __("Online payment is coming soon. For now we'll send you payment details by email.") }}
                </p>
            </div>
        </div>

        <x-ui.modal wire:model="showConfirmModal" :flush="true" class="max-w-md">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                    <x-ui.heading size="lg">{{ $this->isPro ? __('Renew Pro plan') : __('Request upgrade to Pro') }}</x-ui.heading>
                    <x-ui.text class="mt-0.5 text-xs text-ink-muted">
                        {{ __('IDR 99.000 / month · manual bank transfer for now.') }}
                    </x-ui.text>
                </div>

                <div class="flex-1 space-y-3 px-6 py-5 text-sm text-ink-muted">
                    <p>{{ __("We'll email payment instructions to your account and activate Pro for :workspace once payment is confirmed.", ['workspace' => $this->workspace()->name]) }}</p>
                </div>

                <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                    <x-ui.button type="button" variant="ghost" wire:click="$set('showConfirmModal', false)">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="button" variant="primary" icon="paper-plane" wire:click="requestUpgrade">
                        {{ $this->isPro ? __('Send renewal request') : __('Send request') }}
                    </x-ui.button>
                </div>
            </div>
        </x-ui.modal>
    </x-pages::settings.layout>
</section>
