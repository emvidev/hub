{{ __('Your data export is ready') }}

{{ __('The CSV export for :workspace (clients, catalog items, purchases, and charges) is ready to download.', ['workspace' => $workspace->name]) }}

{{ __('Download ZIP archive') }}: {{ $downloadUrl }}

{{ __('This signed link expires in 24 hours.') }}

--
{{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
