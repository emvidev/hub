@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="__('Confirm your email for Hub')"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p style="margin: 0 0 20px;">
        {{ __('Hi :name, confirm your email address to finish setting up Hub.', ['name' => $name]) }}
    </p>

    <x-mail.button
        :href="$url"
        :label="__('Confirm email')"
        :accent-color="$inkAccent"
        text-color="#ffffff"
    />

    <p class="mail-muted" style="margin: 18px 0 0; font-size: 13px; line-height: 20px; color: #71717a;">
        {{ __("This link expires in :minutes minutes. If you didn't create a Hub account, you can ignore this email.", ['minutes' => $expireMinutes]) }}
    </p>

    <x-slot:footer>
        <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
        &middot;
        <a href="{{ route('terms') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Terms') }}</a>
        &middot;
        <a href="{{ route('privacy') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
