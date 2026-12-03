@php
    use App\Support\Currency;
    use Carbon\CarbonImmutable;
@endphp
<x-mail.layout :workspace-name="$workspace->name" :preheader="$workspace->name . ' · ' . $localDate" :logo-url="rtrim((string) config('app.url'), '/').'/images/hub-logo.png'" :logo-alt="config('app.name', 'Hub')" :logo-width="120" :logo-height="40">
    <p style="margin: 0 0 16px 0; font-size: 13px; color: #71717a;">
        {{ __('Daily summary') }} · {{ $localDate }}
    </p>

    {{-- Top summary row --}}
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin: 0 0 22px 0;">
        <tr>
            <td width="48%" style="padding: 14px 16px; background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 8px;">
                <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" style="text-decoration: none; color: inherit; display: block;">
                    <div style="font-size: 12px; font-weight: 600; color: #71717a;">{{ __('Overdue') }}</div>
                    <div style="margin-top: 4px; font-size: 20px; font-weight: 700; color: {{ $sections['overdue']->isNotEmpty() ? '#dc2626' : '#18181b' }};">
                        {{ $overdueTotalFormatted }}
                    </div>
                </a>
            </td>
            <td width="4%"></td>
            <td width="48%" style="padding: 14px 16px; background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 8px;">
                <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" style="text-decoration: none; color: inherit; display: block;">
                    <div style="font-size: 12px; font-weight: 600; color: #71717a;">{{ __('Due today') }}</div>
                    <div style="margin-top: 4px; font-size: 20px; font-weight: 700; color: #18181b;">
                        {{ $dueTodayTotalFormatted }}
                    </div>
                </a>
            </td>
        </tr>
    </table>

    @if ($sections['overdue']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0; color: #dc2626;">{{ __('Overdue payments') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['overdue']->take(10) as $charge)
                @php
                    $daysOverdue = max(1, (int) CarbonImmutable::parse($charge->due_date, $workspace->timezone)->startOfDay()->diffInDays($localToday, false));
                @endphp
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ trans_choice(':count day overdue|:count days overdue', $daysOverdue, ['count' => $daysOverdue]) }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
                </li>
            @endforeach
        </ul>
        @if ($sections['overdue']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['overdue']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['due_today']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0;">{{ __('Due today') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['due_today']->take(10) as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
                </li>
            @endforeach
        </ul>
        @if ($sections['due_today']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['due_today']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if (isset($sections['invoice_to_send']) && $sections['invoice_to_send']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0;">{{ __('Invoice these soon') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['invoice_to_send']->take(10) as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
        @if ($sections['invoice_to_send']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['invoice_to_send']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['due_soon']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0;">{{ __('Due in next 7 days') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['due_soon']->take(10) as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}@if ($charge->invoice_number) · {{ __('Invoice #:number', ['number' => $charge->invoice_number]) }}@endif
                </li>
            @endforeach
        </ul>
        @if ($sections['due_soon']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['due_soon']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['deadlines']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0;">{{ __('Project deadlines (next 3 days)') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['deadlines']->take(10) as $purchase)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $purchase) }}" style="color: #18181b; font-weight: 600;">{{ $purchase->title }}</a>
                    ({{ $purchase->client->displayName() }}) · {{ $purchase->deadline?->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
        @if ($sections['deadlines']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'one_time']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['deadlines']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['generated_yesterday']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0;">{{ __('Recurring payments generated yesterday') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['generated_yesterday']->take(10) as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->displayName() }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
        @if ($sections['generated_yesterday']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('purchases.index', ['filter' => 'recurring']) }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['generated_yesterday']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['bounced_clients']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0; color: #dc2626;">{{ __('Bounced emails') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['bounced_clients']->take(10) as $bouncedClient)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('clients.show', $bouncedClient) }}" style="color: #18181b; font-weight: 600;">{{ $bouncedClient->name }}</a>
                    ({{ $bouncedClient->email }})
                </li>
            @endforeach
        </ul>
        @if ($sections['bounced_clients']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('clients.index') }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['bounced_clients']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($sections['failed_emails']->isNotEmpty())
        <h3 style="font-size: 15px; margin: 20px 0 8px 0; color: #dc2626;">{{ __('Failed client emails') }}</h3>
        <ul style="padding-left: 18px; margin: 0 0 8px 0;">
            @foreach ($sections['failed_emails']->take(10) as $log)
                <li style="margin-bottom: 6px;">
                    {{ $log->recipient_email }} — {{ $log->failure_reason ?: __('Delivery failed') }}
                </li>
            @endforeach
        </ul>
        @if ($sections['failed_emails']->count() > 10)
            <p style="margin: 0 0 12px 0; font-size: 13px;">
                <a href="{{ route('settings.reminders') }}" style="color: #4f46e5;">
                    {{ __('and :count more →', ['count' => $sections['failed_emails']->count() - 10]) }}
                </a>
            </p>
        @endif
    @endif

    <p style="margin: 24px 0 0 0;">
        <a href="{{ route('dashboard') }}" style="display: inline-block; background-color: #4f46e5; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 14px;">
            {{ __('Open dashboard') }}
        </a>
    </p>

    <x-slot:footer>
        <a href="{{ route('terms') }}" style="color: #71717a;">{{ __('Terms') }}</a> · <a href="{{ route('privacy') }}" style="color: #71717a;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
