<?php

use App\Models\Feedback;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My feedback')] class extends Component
{
    #[On('feedback-submitted')]
    public function refreshList(): void
    {
        unset($this->items);
    }

    /**
     * @return Collection<int, Feedback>
     */
    #[Computed]
    public function items(): Collection
    {
        return Feedback::query()
            ->with(['attachments', 'duplicateOf'])
            ->latest()
            ->get();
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

<div class="mx-auto max-w-4xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <x-ui.heading size="xl" level="1">{{ __('My feedback') }}</x-ui.heading>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Bug reports and feature requests submitted from this workspace.') }}</p>
        </div>
        <x-ui.button type="button" x-on:click="$dispatch('open-feedback-sheet')">
            <x-ui.icon name="paper-plane" class="mr-1.5 text-xs" />
            {{ __('Send feedback') }}
        </x-ui.button>
    </div>

    @if ($this->items->isEmpty())
        <x-ui.empty-state
            icon="paper-plane"
            :title="__('No feedback yet')"
            :description="__('Found a bug or have an idea that would make Hub better? Send it straight from here.')"
        >
            <x-ui.button type="button" x-on:click="$dispatch('open-feedback-sheet')">
                {{ __('Send feedback') }}
            </x-ui.button>
        </x-ui.empty-state>
    @else
        <div class="space-y-3">
            @foreach ($this->items as $item)
                <x-ui.card class="space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-md bg-surface-subtle px-2 py-0.5 text-[11px] font-medium text-ink-muted">
                                    {{ $item->typeLabel() }}
                                </span>
                                <x-ui.status-pill :status="$this->statusTone($item->status)" :label="$item->statusLabel()" />
                                <span class="text-xs text-ink-muted">{{ $item->created_at?->diffForHumans() }}</span>
                            </div>
                            <h2 class="text-base font-semibold text-ink">{{ $item->title }}</h2>
                        </div>
                    </div>

                    <p class="whitespace-pre-line text-sm text-ink-muted">{{ $item->description }}</p>

                    @if ($item->status === \App\Models\Feedback::STATUS_DUPLICATE && $item->duplicateOf)
                        <p class="text-xs font-medium text-ink-muted">
                            {{ __('Marked as duplicate of: :title', ['title' => $item->duplicateOf->title]) }}
                        </p>
                    @endif

                    @if ($item->admin_note)
                        <div class="rounded-xl border border-border-subtle bg-surface-subtle px-3.5 py-2.5 text-xs text-ink">
                            <span class="font-semibold">{{ __('Note from Hub:') }}</span>
                            <span class="whitespace-pre-line">{{ $item->admin_note }}</span>
                        </div>
                    @endif

                    @if ($item->attachments->isNotEmpty())
                        <div class="flex flex-wrap gap-2 pt-1">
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
                </x-ui.card>
            @endforeach
        </div>
    @endif
</div>
