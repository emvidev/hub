<?php

use App\Models\PlanPayment;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Subscribers')] class extends Component
{
    use WithPagination;

    public string $statusFilter = 'active';

    public string $search = '';

    public ?string $selectedWorkspaceId = null;

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectWorkspace(string $workspaceId): void
    {
        abort_unless(Gate::allows('admin'), 404);
        $this->selectedWorkspaceId = $workspaceId;
        unset($this->selectedWorkspace, $this->selectedPayments);
    }

    #[On('plan-updated')]
    public function refreshAfterPlanUpdate(): void
    {
        unset($this->subscribers, $this->selectedWorkspace, $this->selectedPayments);
    }

    /**
     * @return LengthAwarePaginator<int, Workspace>
     */
    #[Computed]
    public function subscribers(): LengthAwarePaginator
    {
        abort_unless(Gate::allows('admin'), 404);

        $nowUtc = CarbonImmutable::now('UTC');
        $cutoff90d = $nowUtc->subDays(90);

        $query = Workspace::query()
            ->where(function ($q) use ($cutoff90d): void {
                $q->where('plan', 'pro')
                    ->orWhere(function ($sub) use ($cutoff90d): void {
                        $sub->whereNotNull('plan_expires_at')
                            ->where('plan_expires_at', '>=', $cutoff90d);
                    });
            })
            ->with(['users' => fn ($q) => $q->wherePivot('role', 'owner')])
            ->addSelect([
                'paid_total_idr' => PlanPayment::query()
                    ->selectRaw('COALESCE(SUM(amount_idr), 0)')
                    ->whereColumn('workspace_id', 'workspaces.id')
                    ->where('status', PlanPayment::STATUS_PAID),
                'paid_total_months' => PlanPayment::query()
                    ->selectRaw('COALESCE(SUM(months), 0)')
                    ->whereColumn('workspace_id', 'workspaces.id')
                    ->where('status', PlanPayment::STATUS_PAID),
                'last_paid_at' => PlanPayment::query()
                    ->selectRaw('MAX(paid_at)')
                    ->whereColumn('workspace_id', 'workspaces.id')
                    ->where('status', PlanPayment::STATUS_PAID),
            ]);

        if ($this->statusFilter === 'active') {
            $query->where('plan', 'pro')
                ->whereNotNull('plan_expires_at')
                ->where('plan_expires_at', '>', $nowUtc);
        } elseif ($this->statusFilter === 'expired') {
            $query->where(function ($q) use ($nowUtc): void {
                $q->where('plan', '!=', 'pro')
                    ->orWhereNull('plan_expires_at')
                    ->orWhere('plan_expires_at', '<=', $nowUtc);
            });
        }

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(function ($q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhereHas('users', function ($uq) use ($like): void {
                        $uq->where('workspace_user.role', 'owner')
                            ->where('users.email', 'like', $like);
                    });
            });
        }

        return $query
            ->orderByRaw('CASE WHEN plan_expires_at IS NULL THEN 1 ELSE 0 END, plan_expires_at ASC')
            ->paginate(25);
    }

    #[Computed]
    public function selectedWorkspace(): ?Workspace
    {
        if ($this->selectedWorkspaceId === null) {
            return null;
        }

        return Workspace::query()
            ->with(['users' => fn ($q) => $q->wherePivot('role', 'owner')])
            ->find($this->selectedWorkspaceId);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, PlanPayment>
     */
    #[Computed]
    public function selectedPayments()
    {
        if ($this->selectedWorkspaceId === null) {
            return PlanPayment::query()->whereRaw('1 = 0')->get();
        }

        return PlanPayment::query()
            ->where('workspace_id', $this->selectedWorkspaceId)
            ->latest('created_at')
            ->get();
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Subscribers') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Active Pro workspaces and those ended in the last 90 days.') }}</p>
        </div>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex gap-1 rounded-lg bg-surface-subtle p-1">
            @foreach ([
                'active' => __('Active + Ending soon'),
                'expired' => __('Expired'),
                'all' => __('All'),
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

        <div class="w-full sm:w-72">
            <x-ui.input wire:model.live.debounce.300ms="search" :placeholder="__('Search workspace or owner email…')" />
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-border-subtle bg-surface">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                <tr>
                    <th class="px-4 py-3">{{ __('Workspace') }}</th>
                    <th class="px-4 py-3">{{ __('Owner') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3">{{ __('Pro until') }}</th>
                    <th class="px-4 py-3">{{ __('Paid so far') }}</th>
                    <th class="px-4 py-3">{{ __('Last payment') }}</th>
                    <th class="px-4 py-3">{{ __('Source') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle">
                @forelse ($this->subscribers as $ws)
                    @php
                        $owner = $ws->users->first();
                        $isPro = $ws->isPro();
                        $expiresUtc = $ws->plan_expires_at !== null ? CarbonImmutable::parse($ws->plan_expires_at) : null;
                        $daysLeft = $expiresUtc !== null ? (int) CarbonImmutable::now('UTC')->startOfDay()->diffInDays($expiresUtc->startOfDay(), false) : 0;
                        $paidIdr = (int) ($ws->paid_total_idr ?? 0);
                        $paidMonths = (int) ($ws->paid_total_months ?? 0);
                        $lastPaid = $ws->last_paid_at ? CarbonImmutable::parse($ws->last_paid_at)->timezone('Asia/Jakarta')->format('M j, Y') : '—';
                    @endphp
                    <tr wire:click="selectWorkspace('{{ $ws->id }}')" class="cursor-pointer hover:bg-surface-subtle/60">
                        <td class="px-4 py-3 font-medium text-ink">{{ $ws->name }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $owner !== null ? $owner->email : '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($isPro && $daysLeft <= 7)
                                <x-ui.status-pill status="due_today" :label="__('Ending soon (:days d)', ['days' => max(0, $daysLeft)])" />
                            @elseif ($isPro)
                                <x-ui.status-pill status="received" :label="__('Active')" />
                            @else
                                <x-ui.status-pill status="overdue" :label="__('Expired')" />
                            @endif
                        </td>
                        <td class="px-4 py-3 tabular-nums text-ink">
                            {{ $expiresUtc !== null ? $expiresUtc->timezone('Asia/Jakarta')->format('M j, Y') : '—' }}
                        </td>
                        <td class="px-4 py-3 tabular-nums text-ink">
                            IDR {{ number_format($paidIdr, 0, ',', '.') }} ({{ $paidMonths }}m)
                        </td>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">{{ $lastPaid }}</td>
                        <td class="px-4 py-3 text-ink">{{ $paidIdr > 0 ? __('DOKU') : __('Manual') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('No matching subscribers.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->subscribers->links() }}

    @if ($this->selectedWorkspace !== null)
        @php($selWs = $this->selectedWorkspace)
        <x-ui.modal wire:model="selectedWorkspaceId" :flush="true" class="max-w-xl">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="flex shrink-0 items-center justify-between border-b border-border-subtle px-6 py-4">
                    <div>
                        <x-ui.heading size="lg">{{ $selWs->name }}</x-ui.heading>
                        <x-ui.text size="xs" class="mt-0.5">{{ $selWs->users->first()?->email ?? '—' }}</x-ui.text>
                    </div>
                    <x-ui.button type="button" size="sm" variant="ghost" wire:click="$set('selectedWorkspaceId', null)">{{ __('Close') }}</x-ui.button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                    <livewire:pages::admin.plan-actions :workspace-id="$selWs->id" :key="'sub-plan-'.$selWs->id" />

                    <div class="space-y-2">
                        <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted">{{ __('Plan payments') }}</p>
                        @if ($this->selectedPayments->isEmpty())
                            <p class="text-xs text-ink-muted">{{ __('No DOKU payments recorded.') }}</p>
                        @else
                            <div class="overflow-x-auto rounded-xl border border-border-subtle">
                                <table class="w-full text-left text-xs">
                                    <thead class="border-b border-border-subtle bg-surface-subtle/60 text-ink-muted">
                                        <tr>
                                            <th class="px-3 py-2">{{ __('Date') }}</th>
                                            <th class="px-3 py-2">{{ __('Months') }}</th>
                                            <th class="px-3 py-2">{{ __('Amount') }}</th>
                                            <th class="px-3 py-2">{{ __('Status') }}</th>
                                            <th class="px-3 py-2">{{ __('Channel') }}</th>
                                            <th class="px-3 py-2">{{ __('Order') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-border-subtle">
                                        @foreach ($this->selectedPayments as $pay)
                                            <tr>
                                                <td class="px-3 py-2 tabular-nums text-ink-muted">{{ \Carbon\CarbonImmutable::parse($pay->created_at)->timezone('Asia/Jakarta')->format('M j, Y') }}</td>
                                                <td class="px-3 py-2 tabular-nums">{{ $pay->months }}m</td>
                                                <td class="px-3 py-2 tabular-nums">IDR {{ number_format($pay->amount_idr, 0, ',', '.') }}</td>
                                                <td class="px-3 py-2">{{ ucfirst($pay->status) }}</td>
                                                <td class="px-3 py-2 text-ink-muted">{{ $pay->payment_channel ?? '—' }}</td>
                                                <td class="px-3 py-2 font-mono text-[11px] text-ink-muted">{{ $pay->order_number }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </x-ui.modal>
    @endif
</div>
