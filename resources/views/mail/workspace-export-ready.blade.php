<div style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; color: #18181b; line-height: 1.6;">
    <h2 style="font-size: 18px; margin-bottom: 8px;">{{ __('Your data export is ready') }}</h2>
    <p>{{ __('The CSV export for :workspace (clients, catalog items, purchases, and charges) is ready to download.', ['workspace' => $workspace->name]) }}</p>
    <p style="margin: 24px 0;">
        <a href="{{ $downloadUrl }}" style="display: inline-block; background: #4f46e5; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: 600;">
            {{ __('Download ZIP archive') }}
        </a>
    </p>
    <p style="font-size: 13px; color: #71717a;">
        {{ __('This signed link expires in 24 hours.') }}
    </p>
    <hr style="border: none; border-top: 1px solid #e4e4e7; margin: 24px 0;">
    <p style="font-size: 11px; color: #a1a1aa;">
        <a href="{{ route('terms') }}" style="color: #71717a;">{{ __('Terms') }}</a> · <a href="{{ route('privacy') }}" style="color: #71717a;">{{ __('Privacy') }}</a>
    </p>
</div>
