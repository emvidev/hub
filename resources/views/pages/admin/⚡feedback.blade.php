<?php

use App\Mail\FeedbackStatusUpdatedMail;
use App\Models\Activity;
use App\Models\Feedback;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Feedback Inbox')] class extends Component
{
    public string $typeFilter = '';

    public string $statusFilter = '';

    public string $search = '';

    public ?int $editingId = null;

    public string $editStatus = Feedback::STATUS_NEW;

    public string $editAdminNote = '';

    public string $editDuplicateOfId = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    /**
     * @return Collection<int, Feedback>
     */
    #[Computed]
    public function items(): Collection
    {
        abort_unless(Gate::allows('admin'), 404);

        $query = Feedback::withoutGlobalScope('workspace')
            ->with(['workspace', 'user', 'attachments', 'duplicateOf'])
            ->withCount('duplicates');

        if (in_array($this->typeFilter, [Feedback::TYPE_BUG, Feedback::TYPE_FEATURE], true)) {
            $query->where('type', $this->typeFilter);
        }

        if (in_array($this->statusFilter, Feedback::STATUSES, true)) {
            $query->where('status', $this->statusFilter);
        }

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $sub) use ($like): void {
                $sub->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('workspace', fn (Builder $w): Builder => $w->where('name', 'like', $like))
                    ->orWhereHas('user', fn (Builder $u): Builder => $u->where('email', 'like', $like));
            });
        }

        if ($this->typeFilter === Feedback::TYPE_FEATURE) {
            $query->orderByDesc('duplicates_count')->latest();
        } else {
            $query->latest();
        }

        return $query->limit(100)->get();
    }

    public function startEditing(int $feedbackId): void
    {
        abort_unless(Gate::allows('admin'), 404);

        $feedback = Feedback::withoutGlobalScope('workspace')->findOrFail($feedbackId);
        $this->editingId = $feedback->id;
        $this->editStatus = $feedback->status;
        $this->editAdminNote = (string) ($feedback->admin_note ?? '');
        $this->editDuplicateOfId = $feedback->duplicate_of_id !== null ? (string) $feedback->duplicate_of_id : '';
        $this->resetValidation();
    }

    public function cancelEditing(): void
    {
        $this->editingId = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless(Gate::allows('admin'), 404);

        if ($this->editingId === null) {
            return;
        }

        $feedback = Feedback::withoutGlobalScope('workspace')->with('user')->findOrFail($this->editingId);

        $rules = [
            'editStatus' => ['required', Rule::in(Feedback::STATUSES)],
            'editAdminNote' => ['nullable', 'string', 'max:2000'],
            'editDuplicateOfId' => ['nullable', 'integer', 'exists:feedback,id', Rule::notIn([$feedback->id])],
        ];

        if ($this->editStatus === Feedback::STATUS_DUPLICATE) {
            $rules['editDuplicateOfId'][] = 'required';
        }

        $this->validate($rules);

        $resolvedDuplicateOfId = null;
        if ($this->editStatus === Feedback::STATUS_DUPLICATE && $this->editDuplicateOfId !== '') {
            $cursorId = (int) $this->editDuplicateOfId;
            $visited = [$feedback->id => true];

            while ($cursorId > 0) {
                if (isset($visited[$cursorId])) {
                    $this->addError('editDuplicateOfId', __('Cannot create a duplicate cycle.'));

                    return;
                }

                $visited[$cursorId] = true;
                $target = Feedback::withoutGlobalScope('workspace')->find($cursorId);
                if ($target === null) {
                    break;
                }

                if ($target->duplicate_of_id === null) {
                    $resolvedDuplicateOfId = $target->id;
                    break;
                }

                $cursorId = (int) $target->duplicate_of_id;
            }
        }

        $previousStatus = $feedback->status;
        $statusChanged = $previousStatus !== $this->editStatus;
        $note = trim($this->editAdminNote);

        $feedback->update([
            'status' => $this->editStatus,
            'admin_note' => $note !== '' ? $note : null,
            'duplicate_of_id' => $resolvedDuplicateOfId,
            'status_changed_at' => $statusChanged ? now() : $feedback->status_changed_at,
        ]);

        if ($statusChanged) {
            Activity::create([
                'workspace_id' => $feedback->workspace_id,
                'subject_type' => $feedback->getMorphClass(),
                'subject_id' => (string) $feedback->id,
                'actor_id' => Auth::id(),
                'event' => 'feedback.status_updated',
                'properties' => [
                    'from' => $previousStatus,
                    'to' => $this->editStatus,
                ],
                'created_at' => now(),
            ]);

            if ($feedback->user !== null && in_array($this->editStatus, Feedback::NOTIFIABLE_STATUSES, true)) {
                Mail::to($feedback->user->email)->queue(FeedbackStatusUpdatedMail::fromFeedback($feedback));
            }
        }

        $this->editingId = null;
        unset($this->items);
        $this->dispatch('notify', message: __('Feedback updated.'));
    }

    public function statusTone(string $status): string
    {
        return match ($status) {
            Feedback::STATUS_PLANNED => 'upcoming',
            Feedback::STATUS_RELEASED => 'received',
            Feedback::STATUS_UNDER_REVIEW => 'due_today',
            Feedback::STATUS_DECLINED => 'overdue',
            default => 'neutral',
        };
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Feedback Inbox') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Triage bug reports and feature requests across workspaces.') }}</p>
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <x-ui.input
            wire:model.live.debounce.300ms="search"
            :placeholder="__('Search title, details, workspace, email…')"
        />

        <x-ui.select wire:model.live="typeFilter">
            <option value="">{{ __('All types') }}</option>
            <option value="bug">{{ __('Bug reports') }}</option>
            <option value="feature">{{ __('Feature requests (most requested)') }}</option>
        </x-ui.select>

        <x-ui.select wire:model.live="statusFilter">
            <option value="">{{ __('All statuses') }}</option>
            @foreach (\App\Models\Feedback::STATUSES as $status)
                <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
            @endforeach
        </x-ui.select>
    </div>

    @if ($this->items->isEmpty())
        <x-ui.empty-state
            icon="inbox"
            :title="__('No matching feedback')"
            :description="__('Try adjusting your filters or search query.')"
        />
    @else
        <div class="space-y-3">
            @foreach ($this->items as $item)
                <x-ui.card class="space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-mono text-ink-muted">#{{ $item->id }}</span>
                                <span class="rounded-md bg-surface-subtle px-2 py-0.5 text-[11px] font-medium text-ink-muted">
                                    {{ $item->typeLabel() }}
                                </span>
                                <x-ui.status-pill :status="$this->statusTone($item->status)" :label="$item->statusLabel()" />
                                @if ($item->type === \App\Models\Feedback::TYPE_FEATURE)
                                    <span class="rounded-md bg-surface-subtle px-2 py-0.5 text-[11px] font-semibold text-ink">
                                        {{ trans_choice(':count request|:count requests', 1 + $item->duplicates_count, ['count' => 1 + $item->duplicates_count]) }}
                                    </span>
                                @endif
                            </div>
                            <h2 class="text-base font-semibold text-ink">{{ $item->title }}</h2>
                            <p class="text-xs text-ink-muted">
                                {{ $item->workspace?->name ?? __('Unknown workspace') }}
                                &middot;
                                {{ $item->user?->name ? $item->user->name.' ('.$item->user->email.')' : ($item->user?->email ?? __('Deleted user')) }}
                                &middot;
                                {{ $item->created_at?->toDateTimeString() }}
                                @if ($item->page_url)
                                    &middot; {{ $item->page_url }}
                                @endif
                            </p>
                            @if ($item->user_agent || $item->feature_consent_version || $item->app_version)
                                <p class="text-[11px] text-ink-muted">
                                    @if ($item->user_agent)
                                        <span>{{ __('Browser:') }} {{ $item->user_agent }}</span>
                                    @endif
                                    @if ($item->user_agent && $item->feature_consent_version)
                                        &middot;
                                    @endif
                                    @if ($item->feature_consent_version)
                                        <span>{{ __('Consent:') }} {{ $item->feature_consent_version }} ({{ $item->feature_consent_accepted_at?->toDateTimeString() }})</span>
                                    @endif
                                    @if ($item->app_version)
                                        @if ($item->user_agent || $item->feature_consent_version || $item->app_version)
                                            &middot;
                                        @endif
                                        <span>{{ __('Version:') }} {{ $item->app_version }}</span>
                                    @endif
                                </p>
                            @endif
                        </div>

                        <x-ui.button type="button" size="sm" variant="secondary" wire:click="startEditing({{ $item->id }})">
                            {{ __('Triage') }}
                        </x-ui.button>
                    </div>

                    <p class="whitespace-pre-line text-sm text-ink-muted">{{ $item->description }}</p>

                    @if ($item->status === \App\Models\Feedback::STATUS_DUPLICATE && $item->duplicateOf)
                        <p class="text-xs font-medium text-ink-muted">
                            {{ __('Marked as duplicate of: :title (# :id)', ['title' => $item->duplicateOf->title, 'id' => $item->duplicate_of_id]) }}
                        </p>
                    @endif

                    @if ($item->admin_note)
                        <div class="rounded-xl border border-border-subtle bg-surface-subtle px-3.5 py-2.5 text-xs text-ink">
                            <span class="font-semibold">{{ __('Admin note:') }}</span>
                            <span class="whitespace-pre-line">{{ $item->admin_note }}</span>
                        </div>
                    @endif

                    @if ($item->attachments->isNotEmpty())
                        <div class="flex flex-wrap gap-2">
                            @foreach ($item->attachments as $attachment)
                                <a
                                    href="{{ route('feedback.attachments.show', [$item, $attachment]) }}"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-border-subtle bg-surface-subtle px-2.5 py-1 text-xs font-medium text-ink hover:bg-surface"
                                >
                                    <x-ui.icon name="paperclip" class="text-[11px] text-ink-muted" />
                                    <span>{{ $attachment->original_name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($editingId === $item->id)
                        <form wire:submit="save" class="space-y-3 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.select wire:model.live="editStatus" :label="__('Status')" :error="$errors->first('editStatus')">
                                    @foreach (\App\Models\Feedback::STATUSES as $status)
                                        <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                                    @endforeach
                                </x-ui.select>

                                @if ($editStatus === 'duplicate')
                                    <x-ui.input
                                        wire:model="editDuplicateOfId"
                                        type="number"
                                        :label="__('Duplicate of feedback ID')"
                                        placeholder="123"
                                        :error="$errors->first('editDuplicateOfId')"
                                    />
                                @endif
                            </div>

                            <x-ui.textarea
                                wire:model="editAdminNote"
                                :label="__('Admin note (shown to user)')"
                                :placeholder="__('Optional update shown to the submitter...')"
                                rows="3"
                                :error="$errors->first('editAdminNote')"
                            />

                            <div class="flex items-center justify-end gap-2">
                                <x-ui.button type="button" variant="ghost" wire:click="cancelEditing">
                                    {{ __('Cancel') }}
                                </x-ui.button>
                                <x-ui.button type="submit">
                                    {{ __('Save') }}
                                </x-ui.button>
                            </div>
                        </form>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif
</div>
