<?php

use App\Models\EmailLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Failed Emails')] class extends Component
{
    use WithPagination;

    public string $typeFilter = '';

    #[Url(as: 'search')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '•••';
        }

        $local = $parts[0];
        $domain = $parts[1];
        $first = mb_substr($local, 0, 1);

        return "{$first}•••@{$domain}";
    }

    /**
     * @return LengthAwarePaginator<int, EmailLog>
     */
    #[Computed]
    public function emails(): LengthAwarePaginator
    {
        abort_unless(Gate::allows('admin'), 404);

        $recentIds = EmailLog::withoutGlobalScope('workspace')
            ->whereIn('status', ['failed', 'bounced'])
            ->latest('created_at')
            ->limit(200)
            ->pluck('id');

        $query = EmailLog::withoutGlobalScope('workspace')
            ->with('workspace')
            ->whereIn('id', $recentIds);

        if ($this->typeFilter !== '') {
            $query->where('type', $this->typeFilter);
        }

        $term = mb_strtolower(trim($this->search));
        if ($term !== '') {
            $query->whereRaw('LOWER(recipient_email) = ?', [$term]);
        }

        return $query->latest('created_at')->paginate(25);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Emails') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Last 200 failed and bounced emails across Hub. Recipient addresses are masked.') }}</p>
        </div>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="w-full sm:w-56">
            <x-ui.select wire:model.live="typeFilter">
                <option value="">{{ __('All types') }}</option>
                <option value="digest">{{ __('Digest') }}</option>
                <option value="client_due_soon">{{ __('Client due soon') }}</option>
                <option value="client_due_today">{{ __('Client due today') }}</option>
                <option value="client_overdue">{{ __('Client overdue') }}</option>
                <option value="client_invoice">{{ __('Client invoice') }}</option>
                <option value="hub_invoice">{{ __('Hub invoice') }}</option>
            </x-ui.select>
        </div>

        <div class="w-full sm:w-80">
            <x-ui.input wire:model.live.debounce.300ms="search" :placeholder="__('Exact recipient email to match…')" />
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-border-subtle bg-surface">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                <tr>
                    <th class="px-4 py-3">{{ __('Date') }}</th>
                    <th class="px-4 py-3">{{ __('Type') }}</th>
                    <th class="px-4 py-3">{{ __('Workspace') }}</th>
                    <th class="px-4 py-3">{{ __('Recipient') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                    <th class="px-4 py-3">{{ __('Error') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle">
                @forelse ($this->emails as $log)
                    <tr>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">{{ CarbonImmutable::parse($log->created_at)->timezone('Asia/Jakarta')->format('M j, Y H:i') }}</td>
                        <td class="px-4 py-3 text-ink">{{ str_replace('_', ' ', ucfirst($log->type)) }}</td>
                        <td class="px-4 py-3 text-ink">{{ $log->workspace?->name ?? '—' }}</td>
                        <td class="px-4 py-3 font-mono text-xs text-ink">{{ $this->maskEmail((string) $log->recipient_email) }}</td>
                        <td class="px-4 py-3">
                            <x-ui.status-pill status="overdue" :label="ucfirst($log->status)" />
                        </td>
                        <td class="px-4 py-3 text-xs text-ink-muted" title="{{ $log->error_message ?? '' }}">
                            {{ $log->error_message ? Str::limit($log->error_message, 60) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('No failed or bounced emails.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->emails->links() }}
</div>
