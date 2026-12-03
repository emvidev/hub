@php
    $statusLabel = match ($newStatus) {
        \App\Models\Feedback::STATUS_PLANNED => __('Planned'),
        \App\Models\Feedback::STATUS_RELEASED => __('Released'),
        \App\Models\Feedback::STATUS_DECLINED => __('Declined'),
        default => ucfirst(str_replace('_', ' ', $newStatus)),
    };
@endphp
{{ __('Update on your Hub feedback: :status', ['status' => $statusLabel]) }}

{{ $feedbackTitle }}

{{ __('We updated the status of your Hub feedback to :status.', ['status' => $statusLabel]) }}
@if ($adminNote)

{{ __('Note from Hub') }}:
{{ $adminNote }}
@endif

{{ __('View my feedback') }}: {{ route('feedback.index') }}

---
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
