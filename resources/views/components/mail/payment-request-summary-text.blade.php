@props([
    'workspaceName',
    'clientBusinessName',
    'forLabel',
    'formattedAmount',
    'dueSummaryBox',
    'invoiceNumber' => null,
    'invoiceSentDate' => null,
])
{{ __('Payment request') }}
{{ __('From') }}: {{ $workspaceName }}
{{ __('To') }}: {{ $clientBusinessName }}
{{ __('For') }}: {{ $forLabel }}
{{ __('Amount') }}: {{ $formattedAmount }}
{{ __('Due date') }}: {{ $dueSummaryBox }}
@if ($invoiceNumber)
{{ __('Invoice no.') }}: {{ $invoiceNumber }}
@endif
@if ($invoiceSentDate)
{{ __('We sent you the invoice on :date. Reply to this email if you need it again.', ['date' => $invoiceSentDate]) }}
@endif
