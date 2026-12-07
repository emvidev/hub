@php
    $accentColor = $workspace->emailAccentColor();
    $accentTextColor = $workspace->emailAccentTextColor();

    $paymentDetails = isset($charge) && $charge !== null
        ? $charge->paymentDetails($workspace)
        : [
            'instructions' => is_string($workspace->payment_instructions) && trim($workspace->payment_instructions) !== ''
                ? trim($workspace->payment_instructions)
                : null,
            'link' => is_string($workspace->payment_link) && str_starts_with(strtolower($workspace->payment_link), 'https://')
                ? $workspace->payment_link
                : null,
        ];
    $paymentLink = $paymentDetails['link'];
    $paymentInstructions = $paymentDetails['instructions'];

    $instructionLines = $paymentInstructions !== null
        ? preg_split('/\r\n|\r|\n/', $paymentInstructions) ?: []
        : [];
@endphp
<x-mail.layout
    :workspace-name="$workspace->name"
    :preheader="$preheader"
    :logo-url="$workspace->logoUrl()"
    :logo-alt="$workspace->name"
    :accent-color="$accentColor"
>
    <p style="margin: 0 0 14px;">{{ __('Hi :name,', ['name' => $clientName]) }}</p>

    <p style="margin: 0 0 22px;">
        {!! __(':business sent you an invoice for :item.', [
            'business' => '<strong>'.e($workspace->name).'</strong>',
            'item' => '<strong>'.e($introLabel).'</strong>',
        ]) !!}
    </p>

    <x-mail.payment-request-summary
        :workspace-name="$workspace->name"
        :client-business-name="$clientBusinessName"
        :for-label="$forLabel"
        :formatted-amount="$formattedAmount"
        :due-summary-box="$dueSummaryBox"
        :stripe-color="$accentColor"
        :invoice-number="$invoiceNumber"
    />

    @if ($paymentLink || $paymentInstructions)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 22px;">
            @if ($paymentLink)
                <tr>
                    <td style="padding-bottom: {{ $paymentInstructions ? '16px' : '0' }};">
                        <x-mail.button
                            :href="$paymentLink"
                            :label="__('Pay :amount', ['amount' => $formattedAmount])"
                            :accent-color="$accentColor"
                            :text-color="$accentTextColor"
                        />
                    </td>
                </tr>
            @endif
            @if ($paymentInstructions)
                <tr>
                    <td class="mail-tinted-panel" style="background-color: #f8fafc; border: 1px solid #e4e4e7; border-radius: 8px; padding: 14px 16px;">
                        <div class="mail-muted" style="margin: 0 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #71717a;">
                            {{ __('How to pay') }}
                        </div>
                        <div class="mail-ink" style="font-size: 14px; line-height: 22px; color: #18181b;">
                            @foreach ($instructionLines as $line)
                                @if (trim($line) === '')
                                    <div style="height: 8px;">&nbsp;</div>
                                @else
                                    <div>{{ $line }}</div>
                                @endif
                            @endforeach
                        </div>
                    </td>
                </tr>
            @endif
        </table>
    @endif

    <p style="margin: 22px 0 18px;">
        {{ __('Your invoice PDF is attached. If you have any questions, just reply to this email.') }}
    </p>

    <p style="margin: 0;">
        {{ __('Thank you,') }}<br />
        <strong>{{ $workspace->name }}</strong>
    </p>

    @if (app(\App\Services\PlanEntitlements::class)->showsHubBranding($workspace))
        <x-slot:footer>
            {{ __('Sent with Hub') }} · <a href="https://hub.emvi.dev" class="mail-muted" style="color: #71717a; text-decoration: underline;">hub.emvi.dev</a>
        </x-slot:footer>
    @endif
</x-mail.layout>
