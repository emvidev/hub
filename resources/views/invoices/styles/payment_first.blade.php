<table style="width: 100%; border-collapse: collapse; margin-bottom: 16px;">
    <tr>
        <td style="width: 58%; vertical-align: middle; padding-right: 14px;">
            @if (! empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="" style="max-height: 32px; max-width: 140px; vertical-align: middle; margin-right: 8px;">
            @endif
            <span style="font-size: 14px; font-weight: bold; color: #09090b; vertical-align: middle;">{{ $businessName }}</span>
        </td>
        <td style="width: 42%; vertical-align: middle; text-align: right;">
            @if (! empty($isSample))
                <span class="sample-badge" style="margin-bottom: 0; margin-right: 6px;">{{ __('SAMPLE') }}</span>
            @endif
            <span style="font-size: 11px; font-weight: bold; letter-spacing: 0.06em; color: #52525b;">{{ __('INVOICE') }} {{ $number }}</span>
        </td>
    </tr>
</table>

<div style="background-color: {{ $accent }}; color: {{ $accentText }}; border-radius: 6px; padding: 16px 18px; margin-bottom: 20px;">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="width: 62%; vertical-align: bottom;">
                <div style="font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.1em; color: {{ $accentMutedText }}; margin-bottom: 4px;">{{ __('Amount due') }}</div>
                <div style="font-size: 24px; font-weight: bold; color: {{ $accentText }}; line-height: 1.1;">{{ $amountFormatted }}</div>
            </td>
            <td style="width: 38%; vertical-align: bottom; text-align: right;">
                @if (! empty($dueDate))
                    <div style="font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.1em; color: {{ $accentMutedText }}; margin-bottom: 4px;">{{ __('Due date') }}</div>
                    <div style="font-size: 13px; font-weight: bold; color: {{ $accentText }};">{{ $dueDate }}</div>
                @endif
            </td>
        </tr>
    </table>

    <div style="height: 1px; background-color: {{ $accentMutedText }}; opacity: 0.35; margin: 12px 0;"></div>

    @if ($hasPaymentDetails)
        @if ($paymentInstructions !== null)
            <div style="font-size: 10.5px; color: {{ $accentText }}; line-height: 1.45;">{!! nl2br(e($paymentInstructions)) !!}</div>
        @endif
        <div style="font-size: 10.5px; font-weight: bold; color: {{ $accentText }}; margin-top: 6px;">
            {{ __('Reference: :number', ['number' => $number]) }}
        </div>
        @if ($paymentLink !== null)
            <div style="font-size: 10px; color: {{ $accentMutedText }}; margin-top: 5px;">
                {{ __('Pay online:') }}
                <a href="{{ $paymentLink }}" style="color: {{ $accentText }}; font-weight: bold; text-decoration: underline;">{{ $paymentLink }}</a>
            </div>
        @endif
    @else
        <div style="font-size: 10.5px; color: {{ $accentText }};">
            {{ __('Contact :business for payment details', ['business' => $businessName]) }}@if ($contactEmail !== null) ({{ $contactEmail }})@endif.
        </div>
        <div style="font-size: 10.5px; font-weight: bold; color: {{ $accentText }}; margin-top: 4px;">
            {{ __('Reference: :number', ['number' => $number]) }}
        </div>
    @endif
</div>

<table style="width: 100%; border-collapse: collapse; margin-bottom: 18px;">
    <tr>
        <td style="width: 52%; vertical-align: top; padding-right: 16px;">
            <p class="label">{{ __('Bill to') }}</p>
            <div style="font-size: 12px; font-weight: bold; color: #09090b;">{{ $snapshot['client_name'] ?? '' }}</div>
            @if (! empty($snapshot['client_contact_name']))
                <div class="muted">{{ __('Attn: :name', ['name' => $snapshot['client_contact_name']]) }}</div>
            @endif
            @if (! empty($snapshot['client_email']))
                <div class="muted">{{ $snapshot['client_email'] }}</div>
            @endif
            @if (! empty($snapshot['client_address']))
                <div class="muted" style="margin-top: 2px;">{!! nl2br(e((string) $snapshot['client_address'])) !!}</div>
            @endif
        </td>
        <td style="width: 48%; vertical-align: top; text-align: right;">
            <p class="label" style="text-align: right;">{{ __('From') }}</p>
            <div style="font-size: 11px; font-weight: bold; color: #09090b;">{{ $businessName }}</div>
            @if (! empty($snapshot['business_address']))
                <div class="muted">{!! nl2br(e((string) $snapshot['business_address'])) !!}</div>
            @endif
            @if (! empty($snapshot['business_phone']) || ! empty($snapshot['registration_number']))
                <div class="muted" style="margin-top: 2px;">
                    {{ collect([
                        $snapshot['business_phone'] ?? null,
                        ! empty($snapshot['registration_number']) ? __('Reg. no.: :number', ['number' => $snapshot['registration_number']]) : null,
                    ])->filter()->implode(' · ') }}
                </div>
            @endif
        </td>
    </tr>
</table>

<table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
    <thead>
        <tr>
            <th style="text-align: left; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1px solid #d4d4d8; padding: 0 0 7px 0;">{{ __('Description') }}</th>
            <th style="text-align: right; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1px solid #d4d4d8; padding: 0 0 7px 0;">{{ __('Amount') }}</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td style="padding: 12px 0; border-bottom: 1px solid #e4e4e7; vertical-align: top;">
                <div style="font-size: 12px; font-weight: bold; color: #09090b;">{{ $snapshot['purchase_title'] ?? '' }}</div>
                @if (! empty($snapshot['line_label']))
                    <div class="muted" style="margin-top: 2px;">{{ $snapshot['line_label'] }}</div>
                @endif
            </td>
            <td style="padding: 12px 0; border-bottom: 1px solid #e4e4e7; vertical-align: top; text-align: right; font-size: 12px; font-weight: bold; color: #09090b; white-space: nowrap;">
                {{ $amountFormatted }}
            </td>
        </tr>
    </tbody>
</table>

<table style="width: 100%; border-collapse: collapse; margin-bottom: 18px;">
    <tr>
        <td style="text-align: right; padding: 8px 16px 8px 0; font-size: 11px; font-weight: bold; color: #71717a;">{{ __('Total') }}</td>
        <td style="text-align: right; padding: 8px 0; font-size: 15px; font-weight: bold; color: #09090b; width: 180px;">{{ $amountFormatted }}</td>
    </tr>
</table>

<div class="muted">{{ __('Issued :date', ['date' => $issuedOn]) }}</div>

@if (! empty($snapshot['footer_note']))
    <div class="footer-note" style="margin-top: 8px;">{!! nl2br(e((string) $snapshot['footer_note'])) !!}</div>
@endif

<div class="disclaimer">
    {{ __('This invoice does not include VAT or other taxes and is not a tax invoice.') }}
</div>
@include('invoices.partials.branding')
