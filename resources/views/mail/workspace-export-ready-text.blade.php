{{ __('Your export for :workspace is ready. It contains your clients, catalog, purchases and payments as CSV files.', ['workspace' => $workspace->name]) }}

{{ __('Download export') }}: {{ $downloadUrl }}

{{ __("This link expires in 24 hours, and you'll need to be logged in to use it.") }}

---
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
