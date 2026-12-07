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

    $statusKey = match ($stage) {
        'd-3' => 'upcoming',
        'd0' => 'due_today',
        default => 'overdue',
    };
    $stripeColor = match ($statusKey) {
        'upcoming' => '#4f46e5',
        'due_today' => '#d97706',
        default => '#dc2626',
    };
    $overdueDays = max(1, $daysOverdue);
    $pillLabel = match ($stage) {
        'd-3' => __('DUE IN 3 DAYS'),
        'd0' => __('DUE TODAY'),
        default => $overdueDays === 1
            ? __('1 DAY OVERDUE')
            : __(':count DAYS OVERDUE', ['count' => $overdueDays]),
    };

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
        @if ($chargeKind !== \App\Models\Charge::KIND_RECURRING)
            @if ($stage === 'd0')
                {!! __(':label is due today.', ['label' => '<strong>'.e($paymentLabel).'</strong>']) !!}
            @elseif ($isSecondOverdue)
                {!! __('Following up on our earlier reminder: :label was due on :date, :days ago.', [
                    'label' => '<strong>'.e($paymentLabel).'</strong>',
                    'date' => '<strong>'.e($dueLongSentence).'</strong>',
                    'days' => trans_choice(':count day|:count days', $overdueDays, ['count' => $overdueDays]),
                ]) !!}
            @else
                {!! __("Our records show that :label, due on :date, hasn't been received yet.", [
                    'label' => '<strong>'.e($paymentLabel).'</strong>',
                    'date' => '<strong>'.e($dueLongSentence).'</strong>',
                ]) !!}
            @endif
        @elseif ($stage === 'd-3')
            {!! __('Just a reminder that your payment for :title is due on :date.', [
                'title' => '<strong>'.e($purchaseTitle).'</strong>',
                'date' => '<strong>'.e($dueLongSentence).'</strong>',
            ]) !!}
        @elseif ($stage === 'd0')
            {!! __('Your payment for :title is due today.', [
                'title' => '<strong>'.e($purchaseTitle).'</strong>',
            ]) !!}
        @elseif ($isSecondOverdue)
            {!! __('Following up on our earlier reminder: your payment for :title was due on :date, :days ago.', [
                'title' => '<strong>'.e($purchaseTitle).'</strong>',
                'date' => '<strong>'.e($dueLongSentence).'</strong>',
                'days' => trans_choice(':count day|:count days', $overdueDays, ['count' => $overdueDays]),
            ]) !!}
        @else
            {!! __("Our records show that your payment for :title, due on :date, hasn't been received yet.", [
                'title' => '<strong>'.e($purchaseTitle).'</strong>',
                'date' => '<strong>'.e($dueLongSentence).'</strong>',
            ]) !!}
        @endif
    </p>

    @if (! empty($attachedInvoiceNumber))
        <p style="margin: 0 0 18px;">{{ __('Your invoice :number is attached.', ['number' => $attachedInvoiceNumber]) }}</p>
    @endif

    <x-mail.payment-request-summary
        :workspace-name="$workspace->name"
        :client-business-name="$resolvedClientBusinessName"
        :for-label="$forLabel"
        :formatted-amount="$formattedAmount"
        :due-summary-box="$dueSummaryBox"
        :stripe-color="$stripeColor"
        :status-key="$statusKey"
        :pill-label="$pillLabel"
        :invoice-number="$invoiceNumber"
        :invoice-sent-date="$invoiceSentDate"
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
                                @php
                                    $trimmed = trim($line);
                                    $looksLikeAccount = $trimmed !== '' && (
                                        preg_match('/\b(iban|swift|bic|routing|account|acct|bsb|sort)\b/i', $trimmed) === 1
                                        || preg_match('/\b[A-Z]{2}\d{2}[A-Z0-9]{8,}\b/', $trimmed) === 1
                                        || preg_match('/\d{6,}/', str_replace([' ', '-'], '', $trimmed)) === 1
                                    );
                                @endphp
                                @if ($trimmed === '')
                                    <div style="height: 8px;">&nbsp;</div>
                                @elseif ($looksLikeAccount)
                                    <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 13px; letter-spacing: 0.01em;">{{ $line }}</div>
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
        @if ($stage === 'd-3' || $stage === 'd0')
            {{ __("If you've already paid, thank you. You can ignore this email.") }}
        @elseif ($isSecondOverdue)
            {{ __('If something is holding up the payment, just reply and let us know.') }}
        @else
            {{ __("If you've already paid, thank you, and please ignore this email. If you have any questions, just reply.") }}
        @endif
    </p>

    <p style="margin: 0;">
        {{ __('Thank you,') }}<br>
        <strong>{{ $workspace->name }}</strong>
    </p>

    <x-slot:footer>
        {{ __('Sent on behalf of :workspace using Hub.', ['workspace' => $workspace->name]) }}
        @if (app(\App\Services\PlanEntitlements::class)->showsHubBranding($workspace))
            <div style="margin-top: 4px;">
                {{ __('Sent with Hub') }} · <a href="https://hub.emvi.dev" class="mail-muted" style="color: #71717a; text-decoration: underline;">hub.emvi.dev</a>
            </div>
        @endif
    </x-slot:footer>
</x-mail.layout>
