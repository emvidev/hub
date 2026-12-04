<table style="width: 100%; border-collapse: collapse;">
    <tr>
        <td style="width: 4px; background-color: {{ $accent }};"></td>
        <td style="padding-left: 18px; vertical-align: top;">
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 22px;">
                <tr>
                    <td style="width: 60%; vertical-align: top;">
                        @if (! empty($isSample))
                            <div><span class="sample-badge">{{ __('SAMPLE') }}</span></div>
                        @endif
                        <div style="font-size: 26px; font-weight: normal; color: #09090b; letter-spacing: -0.02em; line-height: 1.1; margin-bottom: 6px;">{{ __('Invoice') }}</div>
                        <div style="font-size: 11.5px; font-weight: bold; color: #09090b;">{{ $number }}</div>
                        <div class="muted">{{ __('Issued :date', ['date' => $issuedOn]) }}</div>
                    </td>
                    <td style="width: 40%; vertical-align: top; text-align: right;">
                        @if (! empty($logoDataUri))
                            <img src="{{ $logoDataUri }}" alt="" class="logo" style="margin-left: auto;">
                        @endif
                    </td>
                </tr>
            </table>

            <table style="width: 100%; border-collapse: collapse; margin-bottom: 22px;">
                <tr>
                    <td style="width: 50%; vertical-align: top; padding-right: 16px;">
                        <p class="label">{{ __('From') }}</p>
                        <div style="font-size: 11.5px; font-weight: bold; color: #09090b;">{{ $businessName }}</div>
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
                    <td style="width: 50%; vertical-align: top;">
                        <p class="label">{{ __('Bill to') }}</p>
                        <div style="font-size: 11.5px; font-weight: bold; color: #09090b;">{{ $snapshot['client_name'] ?? '' }}</div>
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
                </tr>
            </table>

            <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px;">
                <thead>
                    <tr>
                        <th style="text-align: left; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1px solid #d4d4d8; padding: 0 0 7px 0;">{{ __('Description') }}</th>
                        <th style="text-align: right; font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.08em; color: #71717a; border-bottom: 1px solid #d4d4d8; padding: 0 0 7px 0;">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="padding: 13px 0; border-bottom: 1px solid #e4e4e7; vertical-align: top;">
                            <div style="font-size: 12px; font-weight: bold; color: #09090b;">{{ $snapshot['purchase_title'] ?? '' }}</div>
                            @if (! empty($snapshot['line_label']))
                                <div class="muted" style="margin-top: 2px;">{{ $snapshot['line_label'] }}</div>
                            @endif
                        </td>
                        <td style="padding: 13px 0; border-bottom: 1px solid #e4e4e7; vertical-align: top; text-align: right; font-size: 12px; font-weight: bold; color: #09090b; white-space: nowrap;">
                            {{ $amountFormatted }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <table style="width: 100%; border-collapse: collapse; margin-bottom: 18px;">
                <tr>
                    <td style="vertical-align: bottom; font-size: 11px; color: #52525b;">
                        @if (! empty($dueDate))
                            {{ __('Due by :date', ['date' => $dueDate]) }}
                        @endif
                    </td>
                    <td style="vertical-align: bottom; text-align: right;">
                        <span class="label" style="display: block; text-align: right;">{{ __('Total due') }}</span>
                        <span style="font-size: 20px; font-weight: bold; color: #09090b;">{{ $amountFormatted }}</span>
                    </td>
                </tr>
            </table>

            <div style="height: 2px; background-color: #09090b; margin-bottom: 14px;"></div>

            <table style="width: 100%; border-collapse: collapse; margin-bottom: 14px;">
                @if ($hasPaymentDetails)
                    <tr>
                        @if ($paymentInstructions !== null)
                            <td style="width: 48%; vertical-align: top; padding-right: 12px;">
                                <p class="label">{{ __('Pay to') }}</p>
                                <div style="font-size: 10px; color: #18181b; line-height: 1.45;">{!! nl2br(e($paymentInstructions)) !!}</div>
                            </td>
                        @endif
                        <td style="width: 24%; vertical-align: top; padding-right: 12px;">
                            <p class="label">{{ __('Reference') }}</p>
                            <div style="font-size: 10.5px; font-weight: bold; color: #09090b;">{{ $number }}</div>
                        </td>
                        @if ($paymentLink !== null)
                            <td style="width: 28%; vertical-align: top;">
                                <p class="label">{{ __('Online') }}</p>
                                <div style="font-size: 10px;">
                                    <a href="{{ $paymentLink }}" style="color: {{ $accent }}; font-weight: bold;">{{ $paymentLink }}</a>
                                </div>
                            </td>
                        @endif
                    </tr>
                @else
                    <tr>
                        <td style="width: 68%; vertical-align: top; padding-right: 12px;">
                            <p class="label">{{ __('Pay to') }}</p>
                            <div style="font-size: 10.5px; color: #18181b;">
                                {{ __('Contact :business for payment details', ['business' => $businessName]) }}@if ($contactEmail !== null) ({{ $contactEmail }})@endif.
                            </div>
                        </td>
                        <td style="width: 32%; vertical-align: top;">
                            <p class="label">{{ __('Reference') }}</p>
                            <div style="font-size: 10.5px; font-weight: bold; color: #09090b;">{{ $number }}</div>
                        </td>
                    </tr>
                @endif
            </table>

            @if (! empty($snapshot['footer_note']))
                <div class="footer-note">{!! nl2br(e((string) $snapshot['footer_note'])) !!}</div>
            @endif

            <div class="disclaimer">
                {{ __('This invoice does not include VAT or other taxes and is not a tax invoice.') }}
            </div>
            @include('invoices.partials.branding')
        </td>
    </tr>
</table>
