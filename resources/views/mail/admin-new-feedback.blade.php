@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
    $typeLabel = $feedbackType === \App\Models\Feedback::TYPE_BUG ? __('Bug report') : __('Feature request');
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="$typeLabel.': '.$feedbackTitle"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #71717a;">
        {{ $typeLabel }} &middot; #{{ $feedbackId }}
    </p>
    <h2 class="mail-ink" style="margin: 0 0 14px; font-size: 18px; line-height: 24px; font-weight: 600; color: #18181b;">
        {{ $feedbackTitle }}
    </h2>

    <p style="margin: 0 0 16px; white-space: pre-line; font-size: 14px; line-height: 22px; color: #27272a;">{{ $feedbackDescription }}</p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 10px; margin-bottom: 20px;">
        <tr>
            <td style="padding: 12px 16px; font-size: 13px; line-height: 20px; color: #52525b;">
                <div><strong>{{ __('Workspace') }}:</strong> {{ $workspaceName }}</div>
                <div><strong>{{ __('Submitted by') }}:</strong> {{ $submitterEmail }}</div>
                @if ($pageUrl)
                    <div><strong>{{ __('Page') }}:</strong> {{ $pageUrl }}</div>
                @endif
                @if ($attachmentCount > 0)
                    <div><strong>{{ __('Screenshots') }}:</strong> {{ $attachmentCount }}</div>
                @endif
            </td>
        </tr>
    </table>

    <x-mail.button
        :href="route('admin.feedback')"
        :label="__('Open feedback inbox')"
        :accent-color="$inkAccent"
        text-color="#ffffff"
    />

    <x-slot:footer>
        <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
    </x-slot:footer>
</x-mail.layout>
