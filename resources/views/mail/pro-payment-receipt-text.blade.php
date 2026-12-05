{{ __('Payment receipt') }}

{{ __('Thank you for upgrading :workspace to Hub Pro.', ['workspace' => $workspace->name]) }}

{{ __('Order number') }}: {{ $payment->order_number }}
{{ __('Payment date') }}: {{ $paidDateFormatted }}
{{ __('Period') }}: {{ trans_choice(':count month|:count months', $payment->months, ['count' => $payment->months]) }}
{{ __('Amount paid') }}: {{ $amountFormatted }}
{{ __('Payment channel') }}: {{ $channelLabel }}
{{ __('Pro active until :date', ['date' => $proUntilFormatted]) }}

{{ __('Issued by CV. EMVI Teknologi. Questions? Email support@emvi.dev.') }}
