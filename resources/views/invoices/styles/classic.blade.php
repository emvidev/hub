<table style="width: 100%; border-collapse: collapse; margin-bottom: 14px;">
    <tr>
        <td style="width: 60%; vertical-align: top; padding-right: 16px;">
            @if (! empty($logoDataUri))
                <img src="{{ $logoDataUri }}" alt="" class="logo">
            @endif
            <div style="font-size: 15px; font-weight: bold; color: #09090b; margin-bottom: 3px;">{{ $businessName }}</div>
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
        <td style="width: 40%; vertical-align: top; text-align: right;">
            @if (! empty($isSample))
                <div><span class="sample-badge">{{ __('SAMPLE') }}</span></div>
            @endif
            <div style="font-size: 22px; font-weight: bold; letter-spacing: 0.06em; color: {{ $accent }}; margin-bottom: 4px;">{{ __('INVOICE') }}</div>
            <div style="font-size: 13px; font-weight: bold; color: #09090b;">{{ $number }}</div>
        </td>
    </tr>
</table>

<div style="height: 2px; background-color: {{ $accent }}; margin-bottom: 18px;"></div>

<table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
    <tr>
        <td style="width: 60%; vertical-align: top; padding-right: 16px;">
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
        <td style="width: 40%; vertical-align: top; text-align: right;">
            <table style="margin-left: auto; border-collapse: collapse;">
                <tr>
                    <td class="muted" style="padding: 2px 12px 2px 0; text-align: right;">{{ __('Issue date') }}</td>
                    <td style="padding: 2px 0; font-weight: bold; color: #09090b; text-align: right;">{{ $issuedOn }}</td>
                </tr>
                @if (! empty($dueDate))
                    <tr>
                        <td class="muted" style="padding: 2px 12px 2px 0; text-align: right;">{{ __('Due date') }}</td>
                        <td style="padding: 2px 0; font-weight: bold; color: #09090b; text-align: right;">{{ $dueDate }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<table style="width: 100%; border-collapse: collapse; margin-bottom: 8px;">
    <thead>
        <tr>
            <th style="text-align: left; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1.5px solid {{ $accent }}; padding: 0 0 7px 0;">{{ __('Description') }}</th>
            <th style="text-align: right; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1.5px solid {{ $accent }}; padding: 0 0 7px 0;">{{ __('Amount') }}</th>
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

<table style="width: 100%; border-collapse: collapse; margin-bottom: 22px;">
    <tr>
        <td style="text-align: right; padding: 8px 16px 8px 0; font-size: 12px; font-weight: bold; color: #52525b;">{{ __('Total due') }}</td>
        <td style="text-align: right; padding: 8px 0; font-size: 16px; font-weight: bold; color: #09090b; width: 180px;">{{ $amountFormatted }}</td>
    </tr>
</table>

<div style="background-color: {{ $accentTint }}; border: 1px solid {{ $accent }}; border-radius: 4px; padding: 12px 14px; margin-bottom: 16px;">
    <p class="label" style="color: {{ $accent }}; margin-bottom: 6px;">{{ __('How to pay') }}</p>
    @if ($hasPaymentDetails)
        @if ($paymentInstructions !== null)
            <div style="font-size: 10.5px; color: #18181b; line-height: 1.45;">{!! nl2br(e($paymentInstructions)) !!}</div>
        @endif
        <div style="font-size: 10.5px; font-weight: bold; color: #09090b; margin-top: 6px;">
            {{ __('Reference: :number', ['number' => $number]) }}
        </div>
        @if ($paymentLink !== null)
            <div style="font-size: 10px; margin-top: 5px; color: #3f3f46;">
                {{ __('Pay online:') }}
                <a href="{{ $paymentLink }}" style="color: {{ $accent }}; font-weight: bold;">{{ $paymentLink }}</a>
            </div>
        @endif
    @else
        <div style="font-size: 10.5px; color: #18181b;">
            {{ __('Contact :business for payment details', ['business' => $businessName]) }}@if ($contactEmail !== null) ({{ $contactEmail }})@endif.
        </div>
        <div style="font-size: 10.5px; font-weight: bold; color: #09090b; margin-top: 4px;">
            {{ __('Reference: :number', ['number' => $number]) }}
        </div>
    @endif
</div>

@if (! empty($snapshot['footer_note']))
    <div class="footer-note">{!! nl2br(e((string) $snapshot['footer_note'])) !!}</div>
@endif

<div class="disclaimer">
    {{ __('This invoice does not include VAT or other taxes and is not a tax invoice.') }}
</div>
@include('invoices.partials.branding')
