<x-mail.layout :workspace-name="$workspace->name" :preheader="$preheader" :logo-url="$workspace->logoUrl()" :logo-alt="$workspace->name" :logo-height="48">
    @if ($stage === 'd-3')
        <p style="margin: 0 0 18px 0;">
            {!! __('Hi :client, just a heads-up that your payment for <strong>:title</strong> is due on <strong>:date</strong>.', [
                'client' => e($clientName),
                'title' => e($purchaseTitle),
                'date' => e($dueLongSentence),
            ]) !!}
        </p>
    @elseif ($stage === 'd0')
        <p style="margin: 0 0 18px 0;">
            {!! __('Hi :client, your payment for <strong>:title</strong> is due today.', [
                'client' => e($clientName),
                'title' => e($purchaseTitle),
            ]) !!}
        </p>
    @elseif ($isSecondOverdue)
        <p style="margin: 0 0 18px 0;">
            {!! __('Hi :client, following up on our earlier reminder: the payment for <strong>:title</strong> was due on <strong>:date</strong> (:days days ago). If something is holding it up, just reply and let us know.', [
                'client' => e($clientName),
                'title' => e($purchaseTitle),
                'date' => e($overdueShortSubject),
                'days' => max(1, $daysOverdue),
            ]) !!}
        </p>
    @else
        <p style="margin: 0 0 18px 0;">
            {!! __("Hi :client, we haven't received your payment for <strong>:title</strong>, which was due on <strong>:date</strong>. If it's already on its way, thank you, and you can ignore this email.", [
                'client' => e($clientName),
                'title' => e($purchaseTitle),
                'date' => e($overdueShortSubject),
            ]) !!}
        </p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin: 0 0 20px 0; background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 8px;">
        <tr>
            <td style="padding: 18px 20px;">
                <div style="font-size: 28px; font-weight: 700; line-height: 1.2; color: #18181b;">{{ $formattedAmount }}</div>
                @if (in_array($stage, ['d-3', 'd0'], true))
                    <div style="margin-top: 6px; font-size: 14px; font-weight: 600; color: #3f3f46;">
                        {{ __('Due :date', ['date' => $dueSummaryBox]) }}
                    </div>
                @else
                    <div style="margin-top: 6px; font-size: 14px; font-weight: 600; color: #dc2626;">
                        {{ trans_choice(':count day overdue|:count days overdue', max(1, $daysOverdue), ['count' => max(1, $daysOverdue)]) }}
                    </div>
                @endif
                <div style="margin-top: 10px; font-size: 14px; color: #52525b;">
                    {{ $purchaseTitle }}
                    @if ($periodFormatted)
                        · {{ $periodFormatted }}
                    @endif
                    @if ($invoiceNumber)
                        · {{ __('Invoice #:number', ['number' => $invoiceNumber]) }}
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if ($workspace->payment_link || $workspace->payment_instructions)
        @if ($workspace->payment_link)
            <p style="margin: 0 0 16px 0;">
                <a href="{{ $workspace->payment_link }}" style="display: inline-block; background-color: #4f46e5; color: #ffffff; text-decoration: none; padding: 11px 20px; border-radius: 8px; font-weight: 600; font-size: 15px;">
                    {{ __('Pay :amount', ['amount' => $formattedAmount]) }}
                </a>
            </p>
        @endif

        @if ($workspace->payment_instructions)
            <div style="margin: 0 0 18px 0;">
                <div style="font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #52525b; margin-bottom: 6px;">
                    {{ __('How to pay') }}
                </div>
                <div style="font-size: 14px; color: #27272a; line-height: 1.6;">
                    {!! nl2br(e($workspace->payment_instructions)) !!}
                </div>
            </div>
        @endif
    @else
        <p style="margin: 0 0 18px 0; font-size: 14px; color: #3f3f46;">
            {{ __('Reply to this email for payment details.') }}
        </p>
    @endif

    <p style="margin: 0 0 18px 0; font-size: 14px; color: #52525b;">
        {{ __('Already paid? Thank you, just reply and let us know so we can update our records.') }}
    </p>

    <p style="margin: 0; font-size: 15px; color: #18181b;">
        {{ __('Thanks, :workspace', ['workspace' => $workspace->name]) }}
    </p>

    <x-slot:footer>
        {{ __("Sent by Hub on behalf of :workspace. Don't want these reminders? Reply and let :workspace know.", ['workspace' => $workspace->name]) }}
    </x-slot:footer>
</x-mail.layout>
