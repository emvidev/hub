<x-mail.layout
    workspace-name="Hub"
    :preheader="__('Payment receipt for Hub Pro (:order)', ['order' => $payment->order_number])"
    :accent-color="\App\Models\Workspace::INK_ACCENT"
>
    <p style="margin: 0 0 10px; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: #71717a;">
        {{ __('Payment receipt') }}
    </p>

    <p style="margin: 0 0 16px;">
        {{ __('Thank you for upgrading :workspace to Hub Pro.', ['workspace' => $workspace->name]) }}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse; border: 1px solid #e4e4e7; border-radius: 8px; margin: 0 0 20px;">
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a; border-bottom: 1px solid #f4f4f5;">{{ __('Order number') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; font-weight: 600; color: #18181b; text-align: right; border-bottom: 1px solid #f4f4f5;">{{ $payment->order_number }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a; border-bottom: 1px solid #f4f4f5;">{{ __('Payment date') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; color: #18181b; text-align: right; border-bottom: 1px solid #f4f4f5;">{{ $paidDateFormatted }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a; border-bottom: 1px solid #f4f4f5;">{{ __('Period') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; color: #18181b; text-align: right; border-bottom: 1px solid #f4f4f5;">{{ trans_choice(':count month|:count months', $payment->months, ['count' => $payment->months]) }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a; border-bottom: 1px solid #f4f4f5;">{{ __('Amount paid') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; font-weight: 600; color: #18181b; text-align: right; border-bottom: 1px solid #f4f4f5;">{{ $amountFormatted }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a; border-bottom: 1px solid #f4f4f5;">{{ __('Payment channel') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; color: #18181b; text-align: right; border-bottom: 1px solid #f4f4f5;">{{ $channelLabel }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; font-size: 13px; color: #71717a;">{{ __('Plan status') }}</td>
            <td style="padding: 10px 14px; font-size: 13px; font-weight: 600; color: #18181b; text-align: right;">{{ __('Pro active until :date', ['date' => $proUntilFormatted]) }}</td>
        </tr>
    </table>

    <p style="margin: 0 0 16px; font-size: 13px; color: #52525b;">
        {{ __('Issued by CV. EMVI Teknologi. Questions? Email support@emvi.dev.') }}
    </p>
</x-mail.layout>
