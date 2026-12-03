{{ __('Hi :name, confirm your email address to finish setting up Hub.', ['name' => $name]) }}

{{ __('Confirm email') }}: {{ $url }}

{{ __("This link expires in :minutes minutes. If you didn't create a Hub account, you can ignore this email.", ['minutes' => $expireMinutes]) }}

---
{{ __('About Hub') }}: {{ route('about') }} | {{ __('Terms') }}: {{ route('terms') }} | {{ __('Privacy') }}: {{ route('privacy') }}
