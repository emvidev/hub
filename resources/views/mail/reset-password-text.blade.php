{{ __('We got a request to reset the password for your Hub account.') }}

{{ __('Reset password') }}: {{ $url }}

{{ __("This link expires in :minutes minutes. If you didn't ask for this, you can ignore this email; your password won't change.", ['minutes' => $expireMinutes]) }}

---
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
