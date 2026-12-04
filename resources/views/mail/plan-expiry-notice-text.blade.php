@if ($kind === 'expiring_7d')
{{ __('Your Pro plan for :workspace ends on :date.', ['workspace' => $workspace->name, 'date' => $expiryDateFormatted]) }}

{{ __('To renew, open Settings → Plan in Hub and request renewal:') }} {{ route('settings.plan') }}
@else
{{ __('Your Pro plan for :workspace ended on :date, so the workspace is now on the Free plan.', ['workspace' => $workspace->name, 'date' => $expiryDateFormatted]) }}

{{ __('All of your existing clients, purchases, and invoices are safe and unchanged. To return to Pro, visit Settings → Plan:') }} {{ route('settings.plan') }}
@endif
