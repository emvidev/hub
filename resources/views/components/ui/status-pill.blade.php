@props([
    'status' => 'neutral',
    'label' => null,
])

@php
    $normalized = match ($status) {
        'upcoming', 'blue', 'active' => 'upcoming',
        'due_today', 'amber', 'paused' => 'due_today',
        'overdue', 'red' => 'overdue',
        'received', 'paid', 'green', 'completed' => 'received',
        default => 'neutral',
    };

    $pillClasses = match ($normalized) {
        'upcoming' => 'bg-[var(--color-status-upcoming-bg)] text-[var(--color-status-upcoming-text)]',
        'due_today' => 'bg-[var(--color-status-due-today-bg)] text-[var(--color-status-due-today-text)]',
        'overdue' => 'bg-[var(--color-status-overdue-bg)] text-[var(--color-status-overdue-text)]',
        'received' => 'bg-[var(--color-status-received-bg)] text-[var(--color-status-received-text)]',
        default => 'bg-[var(--color-status-neutral-bg)] text-[var(--color-status-neutral-text)]',
    };

    $defaultLabel = match ($normalized) {
        'upcoming' => __('Upcoming'),
        'due_today' => __('Due today'),
        'overdue' => __('Overdue'),
        'received' => __('Received'),
        default => ucfirst((string) $status),
    };
@endphp

<span {{ $attributes->class(['inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', $pillClasses]) }}>
    {{ $label ?? ($slot->isNotEmpty() ? $slot : $defaultLabel) }}
</span>
