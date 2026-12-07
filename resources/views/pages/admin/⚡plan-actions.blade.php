<?php

use App\Actions\SetWorkspacePlan;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $workspaceId = '';

    public int $months = 1;

    public string $note = '';

    public bool $showConfirmModal = false;

    public string $pendingAction = 'pro';

    public string $previewUntilDate = '';

    public function mount(string $workspaceId): void
    {
        abort_unless(Gate::allows('admin'), 404);
        $this->workspaceId = $workspaceId;
    }

    #[Computed]
    public function targetWorkspace(): Workspace
    {
        abort_unless(Gate::allows('admin'), 404);

        return Workspace::query()->findOrFail($this->workspaceId);
    }

    public function setPresetMonths(int $months): void
    {
        abort_unless(Gate::allows('admin'), 404);
        $this->months = max(1, min(24, $months));
    }

    public function openExtendConfirm(SetWorkspacePlan $setPlan): void
    {
        abort_unless(Gate::allows('admin'), 404);

        $this->validate([
            'months' => ['required', 'integer', 'min:1', 'max:24'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        $ws = $this->targetWorkspace();
        $this->pendingAction = 'pro';
        $this->previewUntilDate = $setPlan->previewProUntil($ws, $this->months)
            ->timezone('Asia/Jakarta')
            ->format('M j, Y');
        $this->showConfirmModal = true;
    }

    public function openFreeConfirm(): void
    {
        abort_unless(Gate::allows('admin'), 404);

        $this->validate([
            'note' => ['required', 'string', 'max:500'],
        ]);

        $this->pendingAction = 'free';
        $this->previewUntilDate = '';
        $this->showConfirmModal = true;
    }

    public function applyPlanAction(SetWorkspacePlan $setPlan): void
    {
        abort_unless(Gate::allows('admin'), 404);

        $this->validate([
            'months' => ['required', 'integer', 'min:1', 'max:24'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            abort(403);
        }

        $ws = $this->targetWorkspace();
        $trimmedNote = trim($this->note);

        if ($this->pendingAction === 'free') {
            $setPlan->handle($ws, 'free', 1, $actor, $trimmedNote, bySupport: true);
            $message = __('Workspace set to Free.');
        } else {
            $until = $setPlan->handle($ws, 'pro', $this->months, $actor, $trimmedNote, bySupport: true);
            $dateText = $until?->timezone('Asia/Jakarta')->format('M j, Y') ?? '—';
            $message = __('Pro extended until :date.', ['date' => $dateText]);
        }

        $this->reset(['showConfirmModal', 'note']);
        unset($this->targetWorkspace);
        $this->dispatch('plan-updated');
        $this->dispatch('notify', message: $message);
    }
};
?>

<div class="space-y-3 rounded-xl border border-border-subtle bg-surface-subtle/50 p-4">
    <p class="text-xs font-semibold uppercase tracking-wider text-ink-muted">{{ __('Plan actions') }}</p>

    <div class="flex flex-wrap items-center gap-2">
        @foreach ([1, 3, 12] as $preset)
            <button
                type="button"
                wire:click="setPresetMonths({{ $preset }})"
                @class([
                    'rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors',
                    'border-ink bg-surface text-ink' => $months === $preset,
                    'border-border-subtle bg-surface text-ink-muted hover:text-ink' => $months !== $preset,
                ])
            >
                {{ trans_choice(':count month|:count months', $preset, ['count' => $preset]) }}
            </button>
        @endforeach

        <div class="flex items-center gap-1.5">
            <label class="text-xs text-ink-muted">{{ __('Months') }}</label>
            <input
                type="number"
                min="1"
                max="24"
                wire:model="months"
                class="w-16 rounded-lg border border-border-subtle bg-surface px-2 py-1 text-xs text-ink outline-none focus:border-accent"
            />
        </div>
    </div>

    <x-ui.input
        name="note"
        wire:model="note"
        :label="__('Note (required)')"
        placeholder="e.g. DOKU paid but stuck / complimentary / refund"
        maxlength="500"
        required
    />

    <div class="flex flex-wrap items-center gap-2">
        <x-ui.button type="button" size="sm" variant="primary" wire:click="openExtendConfirm">
            {{ __('Give / extend Pro') }}
        </x-ui.button>

        @if ($this->targetWorkspace->isPro())
            <x-ui.button type="button" size="sm" variant="danger" wire:click="openFreeConfirm">
                {{ __('Set to Free') }}
            </x-ui.button>
        @endif
    </div>

    <x-ui.modal wire:model="showConfirmModal" :flush="true" class="max-w-md">
        <div class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-border-subtle px-6 py-4">
                <x-ui.heading size="lg">
                    {{ $pendingAction === 'free' ? __('Set workspace to Free?') : __('Confirm Pro update') }}
                </x-ui.heading>
            </div>

            <div class="flex-1 space-y-2 px-6 py-5 text-sm text-ink-muted">
                @if ($pendingAction === 'free')
                    <p>{{ __('Pro access for :name will end immediately.', ['name' => $this->targetWorkspace->name]) }}</p>
                @else
                    <p>{{ __('Pro for :name will be active until :date.', ['name' => $this->targetWorkspace->name, 'date' => $previewUntilDate]) }}</p>
                @endif
                <p class="text-xs">{{ __('Note:') }} {{ $note }}</p>
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-border-subtle bg-surface-subtle/60 px-6 py-4">
                <x-ui.button type="button" variant="ghost" wire:click="$set('showConfirmModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="button" :variant="$pendingAction === 'free' ? 'danger' : 'primary'" wire:click="applyPlanAction">
                    {{ __('Confirm') }}
                </x-ui.button>
            </div>
        </div>
    </x-ui.modal>
</div>
