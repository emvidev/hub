@php
    use App\Support\Currency;

    $overdueCount = $sections['overdue']->count();
    $dueTodayCount = $sections['due_today']->count();
    $invoiceToSend = $sections['invoice_to_send'] ?? collect();
    $dueSoonMerged = $sections['due_soon']
        ->concat($invoiceToSend)
        ->unique('id')
        ->sortBy('due_date')
        ->values();
    $dueSoonCount = $dueSoonMerged->count();
    $needInvoiceCount = $workspace->invoice_reminders_enabled
        ? $dueSoonMerged->filter(fn ($charge): bool => $charge->invoice_sent_at === null)->count()
        : 0;
    $deadlinesCount = $sections['deadlines']->count();
    $generatedCount = $sections['generated_yesterday']->count();
    $bouncedCount = $sections['bounced_clients']->count();
    $failedCount = $sections['failed_emails']->count();

    $dueSoonHeading = $needInvoiceCount > 0
        ? __('Due in next 7 days').' ('.trans_choice(':count needs an invoice|:count need an invoice', $needInvoiceCount, ['count' => $needInvoiceCount]).')'
        : __('Due in next 7 days');

    $formatShortDate = function (\Carbon\CarbonInterface $date): string {
        $localized = \Carbon\CarbonImmutable::instance($date)->toMutable();
        $localized->locale(app()->getLocale());

        return $localized->isoFormat('ddd, MMM D');
    };
@endphp
{{ __('Your daily summary') }} — {{ $workspace->name }} ({{ $formatShortDate($localToday) }})
@if (! empty($showInvoiceLimitNotice))

{{ __("You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices.") }} ({{ route('settings.plan') }})
@endif

@if ($overdueCount === 0 && $dueTodayCount === 0)
{{ __('Nothing overdue or due today.') }}
@else
{{ __('Overdue') }}: {{ $overdueTotalFormatted }} ({{ trans_choice('{0} No payments|{1} :count payment|[2,*] :count payments', $overdueCount, ['count' => $overdueCount]) }})
{{ __('Due today') }}: {{ $dueTodayTotalFormatted }} ({{ trans_choice('{0} No payments|{1} :count payment|[2,*] :count payments', $dueTodayCount, ['count' => $dueTodayCount]) }})
@endif

@if ($overdueCount > 0)
{{ __('Overdue') }} ({{ $overdueCount }})
@foreach ($sections['overdue']->take(10) as $charge)
@php
    $days = max(1, (int) $charge->due_date->diffInDays($localToday));
@endphp
- {{ $charge->purchase->title }}@if ($charge->kindLabel()) ({{ $charge->kindLabel() }})@endif ({{ $charge->purchase->client->displayName() }}): {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ trans_choice(':count day overdue|:count days overdue', $days, ['count' => $days]) }}
@endforeach
@if ($overdueCount > 10)
{{ __('and :count more', ['count' => $overdueCount - 10]) }}: {{ route('purchases.index', ['filter' => 'overdue']) }}
@endif

@endif
@if ($dueTodayCount > 0)
{{ __('Due today') }} ({{ $dueTodayCount }})
@foreach ($sections['due_today']->take(10) as $charge)
- {{ $charge->purchase->title }}@if ($charge->kindLabel()) ({{ $charge->kindLabel() }})@endif ({{ $charge->purchase->client->displayName() }}): {{ Currency::format($charge->amount_minor, $charge->currency) }}
@endforeach
@if ($dueTodayCount > 10)
{{ __('and :count more', ['count' => $dueTodayCount - 10]) }}: {{ route('purchases.index', ['filter' => 'unpaid']) }}
@endif

@endif
@if ($dueSoonCount > 0)
{{ $dueSoonHeading }} ({{ $dueSoonCount }})
@foreach ($dueSoonMerged->take(10) as $charge)
@php
    $needsInvoice = $workspace->invoice_reminders_enabled && $charge->invoice_sent_at === null;
@endphp
- {{ $charge->purchase->title }}@if ($charge->kindLabel()) ({{ $charge->kindLabel() }})@endif ({{ $charge->purchase->client->displayName() }}): {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due :date', ['date' => $formatShortDate($charge->due_date)]) }}@if ($needsInvoice) · {{ __('Invoice not sent yet') }} ({{ route('purchases.show', ['purchase' => $charge->purchase, 'send-invoice' => $charge->id]) }})@endif

@endforeach
@if ($dueSoonCount > 10)
{{ __('and :count more', ['count' => $dueSoonCount - 10]) }}: {{ route('purchases.index', ['filter' => 'due_soon']) }}
@endif

@endif
@if ($deadlinesCount > 0)
{{ __('Project deadlines (next 3 days)') }} ({{ $deadlinesCount }})
@foreach ($sections['deadlines']->take(10) as $purchase)
- {{ $purchase->title }} ({{ $purchase->client->displayName() }}) · {{ $purchase->deadline ? $formatShortDate($purchase->deadline) : '' }}
@endforeach

@endif
@if ($generatedCount > 0)
{{ __('Newly scheduled payments') }} ({{ $generatedCount }})
@foreach ($sections['generated_yesterday']->take(10) as $charge)
- {{ $charge->purchase->title }}@if ($charge->kindLabel()) ({{ $charge->kindLabel() }})@endif ({{ $charge->purchase->client->displayName() }}): {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due :date', ['date' => $formatShortDate($charge->due_date)]) }}
@endforeach

@endif
@if ($bouncedCount > 0)
{{ __('Bounced emails') }} ({{ $bouncedCount }})
@foreach ($sections['bounced_clients']->take(10) as $client)
- {{ $client->displayName() }} ({{ $client->email }}): {{ __('emails to this address bounce. Update it to resume reminders.') }}
@endforeach

@endif
@if ($failedCount > 0)
{{ __('Failed client emails') }} ({{ $failedCount }})
@foreach ($sections['failed_emails']->take(10) as $log)
- {{ $log->client?->displayName() ?? $log->recipient_email }}: {{ $log->type === \App\Models\EmailLog::TYPE_CLIENT_INVOICE ? __("Invoice couldn't be sent, please try again.") : __("the reminder for :title couldn't be delivered.", ['title' => $log->purchase?->title ?? __('a payment')]) }}
@endforeach

@endif
{{ __('Open dashboard') }}: {{ route('dashboard') }}

---
{{ __("You're receiving this because the daily summary is on. You can turn it off in") }} {{ __('Settings → Reminders') }}: {{ route('settings.reminders') }}
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
