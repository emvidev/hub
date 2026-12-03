{{ __('Weekly usage report') }} — {{ $dateLabel }}

{{ __('Users (total / verified)') }}: {{ $stats['users_total'] }} / {{ $stats['users_verified'] }}
{{ __('New users (7d / 30d)') }}: {{ $stats['users_new_7d'] }} / {{ $stats['users_new_30d'] }}
{{ __('Workspaces (total / with purchase / active 7d)') }}: {{ $stats['workspaces_total'] }} / {{ $stats['workspaces_with_purchase'] }} / {{ $stats['workspaces_active_7d'] }}
{{ __('Clients') }}: {{ $stats['clients_total'] }}
{{ __('Purchases (total / one-time / recurring)') }}: {{ $stats['purchases_total'] }} / {{ $stats['purchases_one_time'] }} / {{ $stats['purchases_recurring'] }}
{{ __('Payments received (7d)') }}: {{ $stats['payments_received_7d'] }}
{{ __('Client reminders sent (7d / 30d)') }}: {{ $stats['client_reminders_7d'] }} / {{ $stats['client_reminders_30d'] }}
{{ __('Bounces / complaints (30d)') }}: {{ $stats['bounces_30d'] }} / {{ $stats['complaints_30d'] }}
{{ __('Owner digests sent (7d)') }}: {{ $stats['digests_7d'] }}
{{ __('Feedback: new bugs / new feature requests (7d)') }}: {{ $stats['feedback_bugs_7d'] }} / {{ $stats['feedback_features_7d'] }}

{{ __('Open feedback inbox') }}: {{ route('admin.feedback') }}
