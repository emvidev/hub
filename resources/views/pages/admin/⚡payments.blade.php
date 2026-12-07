<?php

use App\Actions\ReconcilePlanPayment;
use App\Models\PlanPayment;
use App\Models\User;
use App\Support\ActionRateLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Payments')] class extends Component
{
    use WithPagination;

    public string $statusFilter = 'needs_attention';

    /** @var array<string, string> */
    public array $checkResults = [];

    public ?string $lastCheckMessage = null;

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function checkWithDoku(string $paymentId, ReconcilePlanPayment $reconcile): void
    {
        abort_unless(Gate::allows('admin'), 404);

        $payment = PlanPayment::query()->findOrFail($paymentId);

        if ($payment->status !== PlanPayment::STATUS_PENDING) {
            return;
        }

        $retryAfter = ActionRateLimiter::hitOrFail('admin-payment-check', $payment->id, 1, 10);
        if ($retryAfter !== null) {
            $message = __('Please wait :seconds seconds before checking this payment again.', ['seconds' => $retryAfter]);
            $this->checkResults[$payment->id] = $message;
            $this->lastCheckMessage = $message;
            $this->dispatch('notify', message: $message);

            return;
        }

        $actor = Auth::user();
        $result = $reconcile->handle($payment, $actor instanceof User ? $actor : null);
        $this->checkResults[$payment->id] = $result['message'];
        $this->lastCheckMessage = $result['message'];
        unset($this->payments);
        $this->dispatch('notify', message: $result['message']);
    }

    /**
     * @return LengthAwarePaginator<int, PlanPayment>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        abort_unless(Gate::allows('admin'), 404);

        $query = PlanPayment::query()
            ->with(['workspace.users' => fn ($q) => $q->wherePivot('role', 'owner')]);

        if ($this->statusFilter === 'needs_attention') {
            $query->where('status', PlanPayment::STATUS_PENDING)
                ->where('created_at', '<', CarbonImmutable::now('UTC')->subMinutes(15));
        } elseif (in_array($this->statusFilter, [PlanPayment::STATUS_PAID, PlanPayment::STATUS_FAILED, PlanPayment::STATUS_EXPIRED], true)) {
            $query->where('status', $this->statusFilter);
        }

        return $query->latest('created_at')->paginate(25);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Payments') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Pro checkout payments and live DOKU status checks.') }}</p>
        </div>
    </div>

    @if ($lastCheckMessage !== null)
        <x-ui.callout color="blue" :heading="__('DOKU status check')">
            {{ $lastCheckMessage }}
        </x-ui.callout>
    @endif

    <div class="flex flex-wrap gap-1 rounded-lg bg-surface-subtle p-1 w-fit">
        @foreach ([
            'needs_attention' => __('Needs attention'),
            'all' => __('All'),
            'paid' => __('Paid'),
            'failed' => __('Failed'),
            'expired' => __('Expired'),
        ] as $key => $label)
            <button
                type="button"
                wire:click="$set('statusFilter', '{{ $key }}')"
                @class([
                    'rounded-md px-3 py-1.5 text-xs font-medium transition-colors',
                    'bg-surface text-ink shadow-xs dark:bg-surface-elevated' => $statusFilter === $key,
                    'text-ink-muted hover:text-ink' => $statusFilter !== $key,
                ])
            >
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-xl border border-border-subtle bg-surface">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                <tr>
                    <th class="px-4 py-3">{{ __('Date') }}</th>
                    <th class="px-4 py-3">{{ __('Workspace') }}</th>
                    <th class="px-4 py-3">{{ __('Owner') }}</th>
                    <th class="px-4 py-3">{{ __('Months') }}</th>
                    <th class="px-4 py-3">{{ __('Amount') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3">{{ __('Channel') }}</th>
                    <th class="px-4 py-3">{{ __('Order') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Action') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle">
                @forelse ($this->payments as $pay)
                    @php
                        $ownerEmail = $pay->workspace?->users->first()?->email ?? $pay->payer_email ?? '—';
                    @endphp
                    <tr>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">{{ CarbonImmutable::parse($pay->created_at)->timezone('Asia/Jakarta')->format('M j, Y H:i') }}</td>
                        <td class="px-4 py-3 font-medium text-ink">{{ $pay->workspace_name }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $ownerEmail }}</td>
                        <td class="px-4 py-3 tabular-nums text-ink">{{ $pay->months }}m</td>
                        <td class="px-4 py-3 tabular-nums text-ink">IDR {{ number_format($pay->amount_idr, 0, ',', '.') }}</td>
                        <td class="px-4 py-3">
                            {{ ucfirst($pay->status) }}
                            @if (isset($checkResults[$pay->id]))
                                <p class="mt-0.5 text-xs text-ink-muted">{{ $checkResults[$pay->id] }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-ink-muted">{{ $pay->payment_channel ?? '—' }}</td>
                        <td class="px-4 py-3 font-mono text-xs text-ink-muted">{{ $pay->order_number }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($pay->status === \App\Models\PlanPayment::STATUS_PENDING)
                                <x-ui.button type="button" size="sm" variant="secondary" wire:click="checkWithDoku('{{ $pay->id }}')" wire:loading.attr="disabled">
                                    {{ __('Check with DOKU now') }}
                                </x-ui.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('No matching payments.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->payments->links() }}
</div>
