@if ($kind === 'daily')
{{ __('Hub sent :sent of :limit emails today — consider upgrading Resend.', ['sent' => $count, 'limit' => $limit]) }}
@else
{{ __('Hub is projected to send :projected of :limit emails this month (:actual sent so far) — consider upgrading Resend.', ['projected' => $count, 'limit' => $limit, 'actual' => $actualMonthSent ?? 0]) }}
@endif

{{ __('Open the admin dashboard:') }} {{ route('admin.dashboard') }}
