<div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; color: #18181b; line-height: 1.6;">
    <p>{{ __('Hi :name,', ['name' => $clientName]) }}</p>

    @if ($reminderType === 'client_due_soon')
        <p>{{ __('This is a friendly reminder from :workspace that a payment is coming up soon.', ['workspace' => $workspace->name]) }}</p>
    @elseif ($reminderType === 'client_due_today')
        <p>{{ __('This is a friendly reminder from :workspace that a payment is due today.', ['workspace' => $workspace->name]) }}</p>
    @else
        <p>{{ __('This is a friendly reminder from :workspace that a payment is past due.', ['workspace' => $workspace->name]) }}</p>
    @endif

    <div style="margin: 20px 0; padding: 16px; border: 1px solid #e4e4e7; border-radius: 8px; background: #fafafa;">
        <p style="margin: 0 0 6px 0;"><strong>{{ __('Item:') }}</strong> {{ $purchaseTitle }}</p>
        @if ($periodFormatted)
            <p style="margin: 0 0 6px 0;"><strong>{{ __('Period:') }}</strong> {{ $periodFormatted }}</p>
        @endif
        <p style="margin: 0 0 6px 0;"><strong>{{ __('Amount:') }}</strong> {{ $formattedAmount }}</p>
        <p style="margin: 0;"><strong>{{ __('Due date:') }}</strong> {{ $dueDateFormatted }}</p>
    </div>

    <p>{{ __("If you've already paid, thank you — please ignore this message or reply to let us know.") }}</p>

    @if ($workspace->contact_email)
        <p style="font-size: 14px; color: #52525b;">
            {{ __('Questions? Contact :email', ['email' => $workspace->contact_email]) }}
        </p>
    @endif

    <hr style="border: none; border-top: 1px solid #e4e4e7; margin: 24px 0;">
    <p style="font-size: 12px; color: #71717a;">
        {{ __('Sent on behalf of :workspace via Hub.', ['workspace' => $workspace->name]) }}
    </p>
    <p style="font-size: 12px; color: #71717a;">
        {{ __("Don't want these reminders? Just reply and let :workspace know.", ['workspace' => $workspace->name]) }}
    </p>
    <p style="font-size: 11px; color: #a1a1aa;">
        <a href="{{ route('terms') }}" style="color: #71717a;">{{ __('Terms') }}</a> · <a href="{{ route('privacy') }}" style="color: #71717a;">{{ __('Privacy') }}</a>
    </p>
</div>
