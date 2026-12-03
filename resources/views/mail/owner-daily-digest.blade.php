@php
    use App\Support\Currency;
@endphp
<div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; color: #18181b; line-height: 1.5;">
    <h2 style="font-size: 18px; margin-bottom: 4px;">{{ $workspace->name }} — {{ __('Daily summary') }}</h2>
    <p style="font-size: 13px; color: #71717a; margin-top: 0;">{{ $localDate }}</p>

    @if ($sections['overdue']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px; color: #dc2626;">{{ __('Overdue payments') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['overdue'] as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->name }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['due_today']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px;">{{ __('Due today') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['due_today'] as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->name }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['due_soon']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px;">{{ __('Due in next 7 days') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['due_soon'] as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->name }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['deadlines']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px;">{{ __('Project deadlines (next 3 days)') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['deadlines'] as $purchase)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $purchase) }}" style="color: #18181b; font-weight: 600;">{{ $purchase->title }}</a>
                    ({{ $purchase->client->name }}) · {{ $purchase->deadline?->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['generated_yesterday']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px;">{{ __('Recurring payments generated yesterday') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['generated_yesterday'] as $charge)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('purchases.show', $charge->purchase) }}" style="color: #18181b; font-weight: 600;">{{ $charge->purchase->title }}</a>
                    ({{ $charge->purchase->client->name }}) — {{ Currency::format($charge->amount_minor, $charge->currency) }} · {{ __('Due') }} {{ $charge->due_date->format('M j, Y') }}
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['bounced_clients']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px; color: #dc2626;">{{ __('Bounced emails') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['bounced_clients'] as $bouncedClient)
                <li style="margin-bottom: 6px;">
                    <a href="{{ route('clients.show', $bouncedClient) }}" style="color: #18181b; font-weight: 600;">{{ $bouncedClient->name }}</a>
                    ({{ $bouncedClient->email }})
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sections['failed_emails']->isNotEmpty())
        <h3 style="font-size: 15px; margin-top: 24px; color: #dc2626;">{{ __('Failed client emails') }}</h3>
        <ul style="padding-left: 18px;">
            @foreach ($sections['failed_emails'] as $log)
                <li style="margin-bottom: 6px;">
                    {{ $log->recipient_email }} — {{ $log->failure_reason ?: __('Delivery failed') }}
                </li>
            @endforeach
        </ul>
    @endif

    <p style="margin-top: 32px; font-size: 12px; color: #71717a;">
        <a href="{{ route('dashboard') }}" style="color: #4f46e5;">{{ __('Open dashboard') }}</a>
    </p>
    <p style="font-size: 11px; color: #a1a1aa;">
        <a href="{{ route('terms') }}" style="color: #71717a;">{{ __('Terms') }}</a> · <a href="{{ route('privacy') }}" style="color: #71717a;">{{ __('Privacy') }}</a>
    </p>
</div>
