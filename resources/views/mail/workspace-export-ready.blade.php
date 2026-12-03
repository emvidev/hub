<x-mail.layout :workspace-name="$workspace->name" :preheader="__('Your data export is ready to download.')" :logo-url="rtrim((string) config('app.url'), '/').'/images/hub-logo.png'" :logo-alt="config('app.name', 'Hub')" :logo-width="120" :logo-height="40">
    <h2 style="font-size: 18px; margin: 0 0 10px 0; color: #18181b;">{{ __('Your data export is ready') }}</h2>
    <p style="margin: 0 0 18px 0;">
        {{ __('The CSV export for :workspace (clients, catalog items, purchases, and charges) is ready to download.', ['workspace' => $workspace->name]) }}
    </p>
    <p style="margin: 0 0 18px 0;">
        <a href="{{ $downloadUrl }}" style="display: inline-block; background-color: #4f46e5; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; font-size: 14px;">
            {{ __('Download ZIP archive') }}
        </a>
    </p>
    <p style="margin: 0; font-size: 13px; color: #71717a;">
        {{ __('This signed link expires in 24 hours.') }}
    </p>

    <x-slot:footer>
        <a href="{{ route('terms') }}" style="color: #71717a;">{{ __('Terms') }}</a> · <a href="{{ route('privacy') }}" style="color: #71717a;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
