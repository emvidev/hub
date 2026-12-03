@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="__('Your Hub data export is ready')"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p style="margin: 0 0 20px;">
        {{ __('Your export for :workspace is ready. It contains your clients, catalog, purchases and payments as CSV files.', ['workspace' => $workspace->name]) }}
    </p>

    <x-mail.button
        :href="$downloadUrl"
        :label="__('Download export')"
        :accent-color="$inkAccent"
        text-color="#ffffff"
    />

    <p class="mail-muted" style="margin: 18px 0 0; font-size: 13px; line-height: 20px; color: #71717a;">
        {{ __("This link expires in 24 hours, and you'll need to be logged in to use it.") }}
    </p>

    <x-slot:footer>
        <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
        &middot;
        <a href="{{ route('terms') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Terms') }}</a>
        &middot;
        <a href="{{ route('privacy') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
