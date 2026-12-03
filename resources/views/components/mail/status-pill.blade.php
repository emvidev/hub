@props([
    'status' => 'neutral',
    'label',
])
@php
    $styles = match ($status) {
        'upcoming' => 'background-color: #eef2ff; color: #3730a3;',
        'due_today' => 'background-color: #fef3c7; color: #92400e;',
        'overdue' => 'background-color: #fee2e2; color: #b91c1c;',
        'received' => 'background-color: #dcfce7; color: #166534;',
        default => 'background-color: #f1f1ee; color: #52555d;',
    };
@endphp
<span class="mail-pill-{{ $status }}" style="display: inline-block; padding: 3px 9px; border-radius: 9999px; font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; line-height: 16px; {{ $styles }}">{{ $label }}</span>
