<?php

use App\Models\AdminAction;
use App\Models\PlanPayment;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Admin log')] class extends Component
{
    use WithPagination;

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    /**
     * @return LengthAwarePaginator<int, AdminAction>
     */
    #[Computed]
    public function actions(): LengthAwarePaginator
    {
        abort_unless(Gate::allows('admin'), 404);

        return AdminAction::query()
            ->with(['adminUser', 'subject'])
            ->latest('created_at')
            ->paginate(25);
    }

    public function subjectLabel(AdminAction $item): string
    {
        $subject = $item->subject;

        if ($subject instanceof Workspace) {
            return $subject->name;
        }

        if ($subject instanceof PlanPayment) {
            return $subject->order_number;
        }

        return $item->subject_id ? (string) $item->subject_id : '—';
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Admin log') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Read-only audit log of plan updates and payment checks.') }}</p>
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-border-subtle bg-surface">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                <tr>
                    <th class="px-4 py-3">{{ __('When') }}</th>
                    <th class="px-4 py-3">{{ __('Who') }}</th>
                    <th class="px-4 py-3">{{ __('Action') }}</th>
                    <th class="px-4 py-3">{{ __('Subject') }}</th>
                    <th class="px-4 py-3">{{ __('Note') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle">
                @forelse ($this->actions as $item)
                    <tr>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">
                            {{ $item->created_at !== null ? CarbonImmutable::parse($item->created_at)->timezone('Asia/Jakarta')->format('M j, Y H:i') : '—' }}
                        </td>
                        <td class="px-4 py-3 text-ink-muted">{{ $item->adminUser?->email ?? '—' }}</td>
                        <td class="px-4 py-3 font-medium text-ink">{{ $item->action }}</td>
                        <td class="px-4 py-3 text-ink">{{ $this->subjectLabel($item) }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $item->note ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('No admin actions recorded yet.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->actions->links() }}
</div>
