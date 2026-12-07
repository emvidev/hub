@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="__('A password was added to your Hub account')"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p style="margin: 0 0 16px;">
        {{ __('A password was added to your Hub account. You can now turn on two-factor login or sign in with your email and password.') }}
    </p>

    <p class="mail-muted" style="margin: 0; font-size: 13px; line-height: 20px; color: #71717a;">
        {{ __("If this wasn't you, contact support@emvi.dev.") }}
    </p>

    <x-slot:footer>
        <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
        &middot;
        <a href="{{ route('terms') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Terms') }}</a>
        &middot;
        <a href="{{ route('privacy') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
