@if ($stage === 'd-3')
{{ __('Hi :client, just a heads-up that your payment for :title is due on :date.', ['client' => $clientName, 'title' => $purchaseTitle, 'date' => $dueLongSentence]) }}
@elseif ($stage === 'd0')
{{ __('Hi :client, your payment for :title is due today.', ['client' => $clientName, 'title' => $purchaseTitle]) }}
@elseif ($isSecondOverdue)
{{ __('Hi :client, following up on our earlier reminder: the payment for :title was due on :date (:days days ago). If something is holding it up, just reply and let us know.', ['client' => $clientName, 'title' => $purchaseTitle, 'date' => $overdueShortSubject, 'days' => max(1, $daysOverdue)]) }}
@else
{{ __("Hi :client, we haven't received your payment for :title, which was due on :date. If it's already on its way, thank you, and you can ignore this email.", ['client' => $clientName, 'title' => $purchaseTitle, 'date' => $overdueShortSubject]) }}
@endif

{{ $formattedAmount }}
@if (in_array($stage, ['d-3', 'd0'], true))
{{ __('Due :date', ['date' => $dueSummaryBox]) }}
@else
{{ trans_choice(':count day overdue|:count days overdue', max(1, $daysOverdue), ['count' => max(1, $daysOverdue)]) }}
@endif
{{ $purchaseTitle }}@if ($periodFormatted) ({{ $periodFormatted }})@endif @if ($invoiceNumber)· {{ __('Invoice #:number', ['number' => $invoiceNumber]) }}@endif

@if ($workspace->payment_link || $workspace->payment_instructions)
@if ($workspace->payment_link)
{{ __('Pay :amount', ['amount' => $formattedAmount]) }}: {{ $workspace->payment_link }}
@endif
@if ($workspace->payment_instructions)
{{ __('How to pay') }}:
{{ $workspace->payment_instructions }}
@endif
@else
{{ __('Reply to this email for payment details.') }}
@endif

{{ __('Already paid? Thank you, just reply and let us know so we can update our records.') }}

{{ __('Thanks, :workspace', ['workspace' => $workspace->name]) }}

--
{{ __("Sent by Hub on behalf of :workspace. Don't want these reminders? Reply and let :workspace know.", ['workspace' => $workspace->name]) }}
