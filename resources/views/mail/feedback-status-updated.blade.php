@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
    $statusLabel = match ($newStatus) {
        \App\Models\Feedback::STATUS_PLANNED => __('Planned'),
        \App\Models\Feedback::STATUS_RELEASED => __('Released'),
        \App\Models\Feedback::STATUS_DECLINED => __('Declined'),
        default => ucfirst(str_replace('_', ' ', $newStatus)),
    };
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="__('Update on your feedback: :title', ['title' => $feedbackTitle])"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p style="margin: 0 0 8px; font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: #71717a;">
        {{ $statusLabel }}
    </p>
    <h2 class="mail-ink" style="margin: 0 0 14px; font-size: 18px; line-height: 24px; font-weight: 600; color: #18181b;">
        {{ $feedbackTitle }}
    </h2>

    <p style="margin: 0 0 16px; font-size: 14px; line-height: 22px; color: #27272a;">
        {{ __('We updated the status of your Hub feedback to :status.', ['status' => $statusLabel]) }}
    </p>

    @if ($adminNote)
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 10px; margin-bottom: 20px;">
            <tr>
                <td style="padding: 12px 16px; font-size: 13px; line-height: 20px; color: #27272a;">
                    <div style="font-weight: 600; margin-bottom: 4px;">{{ __('Note from Hub') }}</div>
                    <div style="white-space: pre-line;">{{ $adminNote }}</div>
                </td>
            </tr>
        </table>
    @endif

    <x-mail.button
        :href="route('feedback.index')"
        :label="__('View my feedback')"
        :accent-color="$inkAccent"
        text-color="#ffffff"
    />

    <x-slot:footer>
        <a href="{{ route('about') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('About Hub') }}</a>
        &middot;
        <a href="{{ route('terms') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Terms') }}</a>
        &middot;
        <a href="{{ route('privacy') }}" class="mail-muted" style="color: #71717a; text-decoration: underline;">{{ __('Privacy') }}</a>
    </x-slot:footer>
</x-mail.layout>
