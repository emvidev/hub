@php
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
    $overdueDays = max(1, $daysOverdue);
@endphp
{{ __('Hi :name,', ['name' => $clientName]) }}

@if ($chargeKind !== \App\Models\Charge::KIND_RECURRING)
@if ($stage === 'd0')
{{ __(':label is due today.', ['label' => $paymentLabel]) }}
@elseif ($isSecondOverdue)
{{ __('Following up on our earlier reminder: :label was due on :date, :days ago.', ['label' => $paymentLabel, 'date' => $dueLongSentence, 'days' => trans_choice(':count day|:count days', $overdueDays, ['count' => $overdueDays])]) }}
@else
{{ __("Our records show that :label, due on :date, hasn't been received yet.", ['label' => $paymentLabel, 'date' => $dueLongSentence]) }}
@endif
@elseif ($stage === 'd-3')
{{ __('Just a reminder that your payment for :title is due on :date.', ['title' => $purchaseTitle, 'date' => $dueLongSentence]) }}
@elseif ($stage === 'd0')
{{ __('Your payment for :title is due today.', ['title' => $purchaseTitle]) }}
@elseif ($isSecondOverdue)
{{ __('Following up on our earlier reminder: your payment for :title was due on :date, :days ago.', ['title' => $purchaseTitle, 'date' => $dueLongSentence, 'days' => trans_choice(':count day|:count days', $overdueDays, ['count' => $overdueDays])]) }}
@else
{{ __("Our records show that your payment for :title, due on :date, hasn't been received yet.", ['title' => $purchaseTitle, 'date' => $dueLongSentence]) }}
@endif
@if (! empty($attachedInvoiceNumber))

{{ __('Your invoice :number is attached.', ['number' => $attachedInvoiceNumber]) }}
@endif

<x-mail.payment-request-summary-text
    :workspace-name="$workspace->name"
    :client-business-name="$resolvedClientBusinessName"
    :for-label="$forLabel"
    :formatted-amount="$formattedAmount"
    :due-summary-box="$dueSummaryBox"
    :invoice-number="$invoiceNumber"
    :invoice-sent-date="$invoiceSentDate"
/>

@if ($paymentLink)
{{ __('Pay :amount', ['amount' => $formattedAmount]) }}: {{ $paymentLink }}

@endif
@if ($paymentInstructions)
{{ __('How to pay') }}:
{{ $paymentInstructions }}

@endif
@if ($stage === 'd-3' || $stage === 'd0')
{{ __("If you've already paid, thank you. You can ignore this email.") }}
@elseif ($isSecondOverdue)
{{ __('If something is holding up the payment, just reply and let us know.') }}
@else
{{ __("If you've already paid, thank you, and please ignore this email. If you have any questions, just reply.") }}
@endif

{{ __('Thank you,') }}
{{ $workspace->name }}

---
{{ __('Sent on behalf of :workspace using Hub.', ['workspace' => $workspace->name]) }}
@if (app(\App\Services\PlanEntitlements::class)->showsHubBranding($workspace))
{{ __('Sent with Hub') }} · hub.emvi.dev (https://hub.emvi.dev)
@endif
