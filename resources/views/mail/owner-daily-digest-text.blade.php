@php
    use App\Support\Currency;
    use Carbon\CarbonImmutable;
@endphp
{{ $workspace->name }} — {{ __('Daily summary') }} ({{ $localDate }})

{{ __('Overdue') }}: {{ $overdueTotalFormatted }}
{{ __('Due today') }}: {{ $dueTodayTotalFormatted }}

@if ($sections['overdue']->isNotEmpty())
{{ __('Overdue payments') }}:
@foreach ($sections['overdue']->take(10) as $charge)
@php
    $daysOverdue = max(1, (int) CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay()->diffInDays($localToday, false));
@endphp
- {{ $charge->purchase->title }} ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ trans_choice(':count day overdue|:count days overdue', $daysOverdue, ['count' => $daysOverdue]) }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
@endforeach
@if ($sections['overdue']->count() > 10)
{{ __('and :count more', ['count' => $sections['overdue']->count() - 10]) }}: {{ route('purchases.index', ['filter' => 'overdue']) }}
@endif

@endif
@if ($sections['due_today']->isNotEmpty())
{{ __('Due today') }}:
@foreach ($sections['due_today']->take(10) as $charge)
- {{ $charge->purchase->title }} ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
@endforeach

@endif
@if (isset($sections['invoice_to_send']) && $sections['invoice_to_send']->isNotEmpty())
{{ __('Invoice these soon') }}:
@foreach ($sections['invoice_to_send']->take(10) as $charge)
- {{ $charge->purchase->title }} ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
@endforeach
@if ($sections['invoice_to_send']->count() > 10)
{{ __('and :count more', ['count' => $sections['invoice_to_send']->count() - 10]) }}: {{ route('purchases.index', ['filter' => 'due_soon']) }}
@endif

@endif
@if ($sections['due_soon']->isNotEmpty())
{{ __('Due in next 7 days') }}:
@foreach ($sections['due_soon']->take(10) as $charge)
- {{ $charge->purchase->title }} ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
@endforeach

@endif
@if ($sections['deadlines']->isNotEmpty())
{{ __('Project deadlines (next 3 days)') }}:
@foreach ($sections['deadlines']->take(10) as $purchase)
- {{ $purchase->title }} ({{ $purchase->client->displayName() }}) · {{ $purchase->deadline?->format('M j, Y') }}
@endforeach

@endif
@if ($sections['generated_yesterday']->isNotEmpty())
{{ __('Recurring payments generated yesterday') }}:
@foreach ($sections['generated_yesterday']->take(10) as $charge)
- {{ $charge->purchase->title }} ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
@endforeach

@endif
@if ($sections['bounced_clients']->isNotEmpty())
{{ __('Bounced emails') }}:
@foreach ($sections['bounced_clients']->take(10) as $bouncedClient)
- {{ $bouncedClient->name }} ({{ $bouncedClient->email }})
@endforeach

@endif
@if ($sections['failed_emails']->isNotEmpty())
{{ __('Failed client emails') }}:
@foreach ($sections['failed_emails']->take(10) as $log)
- {{ $log->recipient_email }} — {{ $log->failure_reason ?: __('Delivery failed') }}
@endforeach

@endif
{{ __('Open dashboard') }}: {{ route('dashboard') }}
{{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
