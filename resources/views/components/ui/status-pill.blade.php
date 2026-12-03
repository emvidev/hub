@props([
    'status' => 'neutral',
    'label' => null,
])

@php
    $normalized = match ($status) {
        'upcoming', 'blue', 'active' => 'upcoming',
        'due_today', 'amber', 'paused' => 'due_today',
        'overdue', 'red' => 'overdue',
        'received', 'paid', 'green', 'delivered' => 'received',
        default => 'neutral',
    };

    $pillClasses = match ($normalized) {
        'upcoming' => 'bg-status-upcoming-bg text-status-upcoming-text',
        'due_today' => 'bg-status-due-today-bg text-status-due-today-text',
        'overdue' => 'bg-status-overdue-bg text-status-overdue-text',
        'received' => 'bg-status-received-bg text-status-received-text',
        default => 'bg-status-neutral-bg text-status-neutral-text',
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
