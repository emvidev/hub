@php
    use App\Support\Currency;

    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';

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
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="$preheader"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p class="mail-muted" style="margin: 0 0 4px; font-size: 13px; color: #71717a;">
        {{ $workspace->name }} &middot; {{ $formatShortDate($localToday) }}
    </p>
    <h1 class="mail-ink" style="margin: 0 0 20px; font-size: 20px; line-height: 26px; font-weight: 700; color: #18181b;">
        {{ __('Your daily summary') }}
    </h1>

    @if ($overdueCount === 0 && $dueTodayCount === 0)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-tinted-panel" style="background-color: #f8fafc; border: 1px solid #e4e4e7; border-radius: 10px;">
            <tr>
                <td class="mail-ink" style="padding: 16px 18px; font-size: 14px; line-height: 20px; font-weight: 500; color: #18181b;">
                    {{ __('Nothing overdue or due today.') }}
                </td>
            </tr>
        </table>
    @else
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
            <tr>
                <td width="50%" valign="top" class="mail-kpi-col" style="padding-right: 6px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #ffffff; border: 1px solid #e4e4e7; border-top: 3px solid #dc2626; border-radius: 10px;">
                        <tr>
                            <td style="padding: 16px 18px;">
                                <div class="mail-muted" style="font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #71717a;">{{ __('Overdue') }}</div>
                                <div class="mail-ink" style="margin-top: 6px; font-size: 24px; line-height: 28px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">{{ $overdueTotalFormatted }}</div>
                                <div class="mail-muted" style="margin-top: 4px; font-size: 12px; color: #71717a;">
                                    {{ trans_choice('{0} No payments|{1} :count payment|[2,*] :count payments', $overdueCount, ['count' => $overdueCount]) }}
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
                <td width="50%" valign="top" class="mail-kpi-col" style="padding-left: 6px;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #ffffff; border: 1px solid #e4e4e7; border-top: 3px solid #d97706; border-radius: 10px;">
                        <tr>
                            <td style="padding: 16px 18px;">
                                <div class="mail-muted" style="font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #71717a;">{{ __('Due today') }}</div>
                                <div class="mail-ink" style="margin-top: 6px; font-size: 24px; line-height: 28px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">{{ $dueTodayTotalFormatted }}</div>
                                <div class="mail-muted" style="margin-top: 4px; font-size: 12px; color: #71717a;">
                                    {{ trans_choice('{0} No payments|{1} :count payment|[2,*] :count payments', $dueTodayCount, ['count' => $dueTodayCount]) }}
                                </div>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    @endif

    @if (! empty($showInvoiceLimitNotice))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-bottom: 16px;">
            <tr>
                <td class="mail-tinted-panel" style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 14px 16px; font-size: 13px; line-height: 20px; color: #92400e;">
                    {{ __("You've used your 10 Hub invoices this month. Upgrade to Pro for unlimited invoices.") }}
                    <a href="{{ route('settings.plan') }}" style="color: #92400e; font-weight: 700; text-decoration: underline;">{{ __('Upgrade to Pro') }}</a>
                </td>
            </tr>
        </table>
    @endif

    @if ($overdueCount > 0)
        <x-mail.section-table :heading="__('Overdue')" :count="$overdueCount">
            @foreach ($sections['overdue']->take(10) as $index => $charge)
                @php
                    $days = max(1, (int) $charge->due_date->diffInDays($localToday));
                @endphp
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ route('purchases.show', $charge->purchase) }}" class="mail-ink" style="font-size: 14px; font-weight: 600; color: #18181b; text-decoration: none;">
                            {{ $charge->purchase->title }}@if ($charge->kindLabel()) · {{ $charge->kindLabel() }}@endif
                        </a>
                        <div class="mail-muted" style="margin-top: 2px; font-size: 12px; color: #71717a;">
                            {{ $charge->purchase->client->displayName() }}
                        </div>
                    </td>
                    <td align="right" valign="top" class="mail-divider" style="padding: 12px 16px; text-align: right; white-space: nowrap;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <div class="mail-ink" style="font-size: 14px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">
                            {{ Currency::format($charge->amount_minor, $charge->currency) }}
                        </div>
                        <div style="margin-top: 4px;">
                            <x-mail.status-pill status="overdue" :label="trans_choice(':count day overdue|:count days overdue', $days, ['count' => $days])" />
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
        @if ($overdueCount > 10)
            <p class="mail-muted" style="margin: 6px 0 0; font-size: 12px; color: #71717a;">
                <a href="{{ route('purchases.index', ['filter' => 'overdue']) }}" class="mail-ink" style="color: #18181b; text-decoration: underline;">
                    {{ __('and :count more', ['count' => $overdueCount - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($dueTodayCount > 0)
        <x-mail.section-table :heading="__('Due today')" :count="$dueTodayCount">
            @foreach ($sections['due_today']->take(10) as $index => $charge)
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ route('purchases.show', $charge->purchase) }}" class="mail-ink" style="font-size: 14px; font-weight: 600; color: #18181b; text-decoration: none;">
                            {{ $charge->purchase->title }}@if ($charge->kindLabel()) · {{ $charge->kindLabel() }}@endif
                        </a>
                        <div class="mail-muted" style="margin-top: 2px; font-size: 12px; color: #71717a;">
                            {{ $charge->purchase->client->displayName() }}
                        </div>
                    </td>
                    <td align="right" valign="top" class="mail-divider" style="padding: 12px 16px; text-align: right; white-space: nowrap;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <div class="mail-ink" style="font-size: 14px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">
                            {{ Currency::format($charge->amount_minor, $charge->currency) }}
                        </div>
                        <div style="margin-top: 4px;">
                            <x-mail.status-pill status="due_today" :label="__('Due today')" />
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
        @if ($dueTodayCount > 10)
            <p class="mail-muted" style="margin: 6px 0 0; font-size: 12px; color: #71717a;">
                <a href="{{ route('purchases.index', ['filter' => 'unpaid']) }}" class="mail-ink" style="color: #18181b; text-decoration: underline;">
                    {{ __('and :count more', ['count' => $dueTodayCount - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($dueSoonCount > 0)
        <x-mail.section-table :heading="$dueSoonHeading" :count="$dueSoonCount">
            @foreach ($dueSoonMerged->take(10) as $index => $charge)
                @php
                    $needsInvoice = $workspace->invoice_reminders_enabled && $charge->invoice_sent_at === null;
                @endphp
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ $needsInvoice ? route('purchases.show', ['purchase' => $charge->purchase, 'send-invoice' => $charge->id]) : route('purchases.show', $charge->purchase) }}" class="mail-ink" style="font-size: 14px; font-weight: 600; color: #18181b; text-decoration: none;">
                            {{ $charge->purchase->title }}@if ($charge->kindLabel()) · {{ $charge->kindLabel() }}@endif
                        </a>
                        <div class="mail-muted" style="margin-top: 2px; font-size: 12px; color: #71717a;">
                            {{ $charge->purchase->client->displayName() }}
                            @if ($needsInvoice)
                                <a href="{{ route('purchases.show', ['purchase' => $charge->purchase, 'send-invoice' => $charge->id]) }}" style="color: #d97706; font-weight: 600; text-decoration: none;"> &middot; {{ __('Invoice not sent yet') }}</a>
                            @endif
                        </div>
                    </td>
                    <td align="right" valign="top" class="mail-divider" style="padding: 12px 16px; text-align: right; white-space: nowrap;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <div class="mail-ink" style="font-size: 14px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">
                            {{ Currency::format($charge->amount_minor, $charge->currency) }}
                        </div>
                        <div style="margin-top: 4px;">
                            <x-mail.status-pill status="upcoming" :label="__('Due :date', ['date' => $formatShortDate($charge->due_date)])" />
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
        @if ($dueSoonCount > 10)
            <p class="mail-muted" style="margin: 6px 0 0; font-size: 12px; color: #71717a;">
                <a href="{{ route('purchases.index', ['filter' => 'due_soon']) }}" class="mail-ink" style="color: #18181b; text-decoration: underline;">
                    {{ __('and :count more', ['count' => $dueSoonCount - 10]) }}
                </a>
            </p>
        @endif
    @endif

    @if ($deadlinesCount > 0)
        <x-mail.section-table :heading="__('Project deadlines (next 3 days)')" :count="$deadlinesCount">
            @foreach ($sections['deadlines']->take(10) as $index => $purchase)
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ route('purchases.show', $purchase) }}" class="mail-ink" style="font-size: 14px; font-weight: 600; color: #18181b; text-decoration: none;">
                            {{ $purchase->title }}
                        </a>
                        <div class="mail-muted" style="margin-top: 2px; font-size: 12px; color: #71717a;">
                            {{ $purchase->client->displayName() }}
                        </div>
                    </td>
                    <td align="right" valign="middle" class="mail-divider" style="padding: 12px 16px; text-align: right; white-space: nowrap;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <x-mail.status-pill status="neutral" :label="$purchase->deadline ? $formatShortDate($purchase->deadline) : ''" />
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
    @endif

    @if ($generatedCount > 0)
        <x-mail.section-table :heading="__('Newly scheduled payments')" :count="$generatedCount">
            @foreach ($sections['generated_yesterday']->take(10) as $index => $charge)
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ route('purchases.show', $charge->purchase) }}" class="mail-ink" style="font-size: 14px; font-weight: 600; color: #18181b; text-decoration: none;">
                            {{ $charge->purchase->title }}@if ($charge->kindLabel()) · {{ $charge->kindLabel() }}@endif
                        </a>
                        <div class="mail-muted" style="margin-top: 2px; font-size: 12px; color: #71717a;">
                            {{ $charge->purchase->client->displayName() }}
                        </div>
                    </td>
                    <td align="right" valign="top" class="mail-divider" style="padding: 12px 16px; text-align: right; white-space: nowrap;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <div class="mail-ink" style="font-size: 14px; font-weight: 700; color: #18181b; font-variant-numeric: tabular-nums;">
                            {{ Currency::format($charge->amount_minor, $charge->currency) }}
                        </div>
                        <div style="margin-top: 4px;">
                            <x-mail.status-pill status="upcoming" :label="__('Due :date', ['date' => $formatShortDate($charge->due_date)])" />
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
    @endif

    @if ($bouncedCount > 0)
        <x-mail.section-table :heading="__('Bounced emails')" :count="$bouncedCount">
            @foreach ($sections['bounced_clients']->take(10) as $index => $client)
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px; font-size: 13px; line-height: 20px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        <a href="{{ route('clients.show', $client) }}" class="mail-ink" style="font-weight: 600; color: #18181b; text-decoration: underline;">
                            {{ $client->displayName() }}
                        </a>
                        <span class="mail-muted" style="color: #71717a;">({{ $client->email }}):</span>
                        <span class="mail-ink" style="color: #18181b;">{{ __('emails to this address bounce. Update it to resume reminders.') }}</span>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
    @endif

    @if ($failedCount > 0)
        <x-mail.section-table :heading="__('Failed client emails')" :count="$failedCount">
            @foreach ($sections['failed_emails']->take(10) as $index => $log)
                @php
                    $failedClient = $log->client;
                    $failedPurchase = $log->purchase;
                @endphp
                <tr>
                    <td class="mail-divider" style="padding: 12px 16px; font-size: 13px; line-height: 20px;{{ $index > 0 ? ' border-top: 1px solid #f4f4f5;' : '' }}">
                        @if ($failedClient)
                            <a href="{{ route('clients.show', $failedClient) }}" class="mail-ink" style="font-weight: 600; color: #18181b; text-decoration: underline;">
                                {{ $failedClient->displayName() }}
                            </a><span class="mail-ink" style="color: #18181b;">:</span>
                        @else
                            <strong class="mail-ink" style="color: #18181b;">{{ $log->recipient_email }}:</strong>
                        @endif
                        <span class="mail-ink" style="color: #18181b;">
                            @if ($log->type === \App\Models\EmailLog::TYPE_CLIENT_INVOICE)
                                {{ __("Invoice couldn't be sent, please try again.") }}
                            @else
                                {{ __("the reminder for :title couldn't be delivered.", ['title' => $failedPurchase?->title ?? __('a payment')]) }}
                            @endif
                        </span>
                    </td>
                </tr>
            @endforeach
        </x-mail.section-table>
    @endif

    <div style="margin-top: 28px;">
        <x-mail.button
            :href="route('dashboard')"
            :label="__('Open dashboard')"
            :accent-color="$inkAccent"
            text-color="#ffffff"
        />
    </div>

    <x-slot:footer>
        <div>
            {{ __("You're receiving this because the daily summary is on. You can turn it off in") }}
            <a href="{{ route('settings.reminders') }}" class="mail-ink" style="color: #18181b; text-decoration: underline;">{{ __('Settings → Reminders') }}</a>.
        </div>
        <div style="margin-top: 6px;">
            <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
            &middot;
            <a href="{{ route('terms') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Terms') }}</a>
            &middot;
            <a href="{{ route('privacy') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Privacy') }}</a>
        </div>
    </x-slot:footer>
</x-mail.layout>
