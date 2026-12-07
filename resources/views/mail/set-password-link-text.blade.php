{{ __('Click the link below to add a password to your Hub account.') }}

{{ __('Set password') }}: {{ $url }}

{{ __("This link expires in :minutes minutes. If you didn't ask for this, you can ignore this email; your account won't change.", ['minutes' => $expireMinutes]) }}

---
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
