@props([
    'workspaceName',
    'clientBusinessName',
    'forLabel',
    'formattedAmount',
    'dueSummaryBox',
    'stripeColor' => '#18181b',
    'statusKey' => null,
    'pillLabel' => null,
    'invoiceNumber' => null,
    'invoiceSentDate' => null,
])
<x-mail.card :stripe-color="$stripeColor">
    <div style="margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
        <span class="mail-muted" style="font-size: 11px; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: #71717a;">
            {{ __('Payment request') }}
        </span>
        @if ($statusKey && $pillLabel)
            <span style="margin-left: 8px;">
                <x-mail.status-pill :status="$statusKey" :label="$pillLabel" />
            </span>
        @endif
    </div>
    <div class="mail-ink" style="margin: 0 0 16px; font-size: 32px; line-height: 36px; font-weight: 700; letter-spacing: -0.02em; color: #18181b; font-variant-numeric: tabular-nums;">
        {{ $formattedAmount }}
    </div>
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
        <x-mail.detail-row :label="__('From')" :value="$workspaceName" />
        <x-mail.detail-row :label="__('To')" :value="$clientBusinessName" />
        <x-mail.detail-row :label="__('For')" :value="$forLabel" />
        <x-mail.detail-row :label="__('Due date')" :value="$dueSummaryBox" />
        @if ($invoiceNumber)
            <x-mail.detail-row :label="__('Invoice no.')" :value="$invoiceNumber" />
        @endif
        @if ($invoiceSentDate)
            <x-mail.detail-row
                :label="__('Invoice sent on :date', ['date' => $invoiceSentDate])"
                :value="__('We sent you the invoice on :date. Reply to this email if you need it again.', ['date' => $invoiceSentDate])"
            />
        @endif
    </table>
</x-mail.card>
