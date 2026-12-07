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
@endphp
{{ __('Hi :name,', ['name' => $clientName]) }}

{{ __(':business sent you an invoice for :item.', ['business' => $workspace->name, 'item' => $introLabel]) }}

<x-mail.payment-request-summary-text
    :workspace-name="$workspace->name"
    :client-business-name="$clientBusinessName"
    :for-label="$forLabel"
    :formatted-amount="$formattedAmount"
    :due-summary-box="$dueSummaryBox"
    :invoice-number="$invoiceNumber"
/>

@if ($paymentLink)
{{ __('Pay :amount', ['amount' => $formattedAmount]) }}: {{ $paymentLink }}

@endif
@if ($paymentInstructions)
{{ __('How to pay') }}:
{{ $paymentInstructions }}

@endif
{{ __('Your invoice PDF is attached. If you have any questions, just reply to this email.') }}

{{ __('Thank you,') }}
{{ $workspace->name }}
@if (app(\App\Services\PlanEntitlements::class)->showsHubBranding($workspace))

---
{{ __('Sent with Hub') }} · hub.emvi.dev (https://hub.emvi.dev)
@endif
