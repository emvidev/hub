@php
    use App\Support\Currency;

    $accent = $snapshot['brand_color'] ?? '#18181b';
    $amountFormatted = Currency::format((int) ($snapshot['amount_minor'] ?? 0), (string) ($snapshot['currency'] ?? 'USD'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Invoice') }} {{ $number }}</title>
    <style>
        @page {
            margin: 28px 34px;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 12px;
            line-height: 1.45;
            color: #18181b;
            margin: 0;
            padding: 0;
        }
        .accent-bar {
            height: 5px;
            background-color: {{ $accent }};
            margin-bottom: 24px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 28px;
        }
        .header-table td {
            vertical-align: top;
        }
        .logo {
            max-height: 44px;
            max-width: 150px;
            margin-bottom: 10px;
        }
        .business-name {
            font-size: 16px;
            font-weight: 700;
            color: #09090b;
            margin: 0 0 4px 0;
        }
        .muted {
            color: #52525b;
            font-size: 11px;
        }
        .invoice-title {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: {{ $accent }};
            text-align: right;
            margin: 0 0 6px 0;
        }
        .sample-badge {
            display: inline-block;
            background-color: #fef3c7;
            color: #92400e;
            border: 1px solid #f59e0b;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 8px;
            border-radius: 4px;
            margin-bottom: 8px;
        }
        .meta-table {
            margin-left: auto;
            border-collapse: collapse;
        }
        .meta-table td {
            padding: 2px 0 2px 14px;
            font-size: 11px;
        }
        .meta-label {
            color: #71717a;
            text-align: right;
        }
        .meta-value {
            font-weight: 600;
            text-align: right;
            color: #09090b;
        }
        .bill-to {
            margin-bottom: 24px;
            padding: 12px 14px;
            background-color: #fafafa;
            border: 1px solid #e4e4e7;
            border-radius: 6px;
        }
        .section-label {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #71717a;
            margin: 0 0 5px 0;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .items-table th {
            text-align: left;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #71717a;
            border-bottom: 2px solid {{ $accent }};
            padding: 8px 6px;
        }
        .items-table th.right,
        .items-table td.right {
            text-align: right;
        }
        .items-table td {
            padding: 12px 6px;
            border-bottom: 1px solid #e4e4e7;
            vertical-align: top;
        }
        .item-title {
            font-weight: 600;
            color: #09090b;
        }
        .item-sub {
            font-size: 11px;
            color: #52525b;
            margin-top: 2px;
        }
        .total-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 26px;
        }
        .total-label {
            text-align: right;
            padding: 8px 12px 8px 0;
            font-size: 12px;
            font-weight: 600;
            color: #52525b;
        }
        .total-value {
            text-align: right;
            padding: 8px 6px;
            font-size: 16px;
            font-weight: 700;
            color: #09090b;
            width: 180px;
            border-top: 2px solid {{ $accent }};
        }
        .payment-box {
            border-top: 1px solid #e4e4e7;
            padding-top: 14px;
            margin-bottom: 18px;
        }
        .footer-note {
            margin-top: 18px;
            font-size: 11px;
            color: #3f3f46;
        }
        .disclaimer {
            margin-top: 22px;
            padding-top: 10px;
            border-top: 1px solid #e4e4e7;
            font-size: 10px;
            color: #71717a;
        }
    </style>
</head>
<body>
    <div class="accent-bar"></div>

    <table class="header-table">
        <tr>
            <td style="width: 55%; padding-right: 16px;">
                @if (! empty($logoDataUri))
                    <img src="{{ $logoDataUri }}" alt="" class="logo">
                @endif
                <p class="business-name">{{ $snapshot['business_name'] ?? '' }}</p>
                @if (! empty($snapshot['business_address']))
                    <div class="muted">{!! nl2br(e((string) $snapshot['business_address'])) !!}</div>
                @endif
                @if (! empty($snapshot['business_phone']))
                    <div class="muted">{{ $snapshot['business_phone'] }}</div>
                @endif
                @if (! empty($snapshot['registration_number']))
                    <div class="muted">{{ __('Reg. no.: :number', ['number' => $snapshot['registration_number']]) }}</div>
                @endif
            </td>
            <td style="width: 45%; text-align: right;">
                @if (! empty($isSample))
                    <div class="sample-badge">{{ __('SAMPLE') }}</div>
                @endif
                <h1 class="invoice-title">{{ __('INVOICE') }}</h1>
                <table class="meta-table">
                    <tr>
                        <td class="meta-label">{{ __('Invoice no.') }}</td>
                        <td class="meta-value">{{ $number }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">{{ __('Issue date') }}</td>
                        <td class="meta-value">{{ $issuedOn }}</td>
                    </tr>
                    @if (! empty($dueDate))
                        <tr>
                            <td class="meta-label">{{ __('Due date') }}</td>
                            <td class="meta-value">{{ $dueDate }}</td>
                        </tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <div class="bill-to">
        <p class="section-label">{{ __('Bill to') }}</p>
        <div style="font-weight: 600; color: #09090b;">{{ $snapshot['client_name'] ?? '' }}</div>
        @if (! empty($snapshot['client_contact_name']))
            <div class="muted">{{ __('Attn: :name', ['name' => $snapshot['client_contact_name']]) }}</div>
        @endif
        @if (! empty($snapshot['client_address']))
            <div class="muted" style="margin-top: 2px;">{!! nl2br(e((string) $snapshot['client_address'])) !!}</div>
        @endif
    </div>

    <table class="items-table">
        <thead>
            <tr>
                <th>{{ __('Description') }}</th>
                <th class="right">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div class="item-title">{{ $snapshot['purchase_title'] ?? '' }}</div>
                    @if (! empty($snapshot['line_label']))
                        <div class="item-sub">{{ $snapshot['line_label'] }}</div>
                    @endif
                </td>
                <td class="right" style="font-weight: 600; white-space: nowrap;">{{ $amountFormatted }}</td>
            </tr>
        </tbody>
    </table>

    <table class="total-table">
        <tr>
            <td class="total-label">{{ __('Total') }}</td>
            <td class="total-value">{{ $amountFormatted }}</td>
        </tr>
    </table>

    @if (! empty($snapshot['payment_instructions']) || ! empty($snapshot['payment_link']))
        <div class="payment-box">
            <p class="section-label">{{ __('Payment details') }}</p>
            @if (! empty($snapshot['payment_instructions']))
                <div class="muted" style="color: #27272a;">{!! nl2br(e((string) $snapshot['payment_instructions'])) !!}</div>
            @endif
            @if (! empty($snapshot['payment_link']))
                <div class="muted" style="margin-top: 6px;">
                    {{ __('Pay online:') }}
                    <a href="{{ $snapshot['payment_link'] }}" style="color: {{ $accent }};">{{ $snapshot['payment_link'] }}</a>
                </div>
            @endif
        </div>
    @endif

    @if (! empty($snapshot['footer_note']))
        <div class="footer-note">{!! nl2br(e((string) $snapshot['footer_note'])) !!}</div>
    @endif

    <div class="disclaimer">
        {{ __('This invoice does not include VAT or other taxes and is not a tax invoice.') }}
    </div>
</body>
</html>
