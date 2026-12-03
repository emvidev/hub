@php
    $inkAccent = \App\Models\Workspace::INK_ACCENT;
    $logoUrl = rtrim((string) config('app.url'), '/').'/images/hub-logo.png';
@endphp
<x-mail.layout
    :workspace-name="config('app.name', 'Hub')"
    :preheader="__('Weekly usage counts for :date', ['date' => $dateLabel])"
    :logo-url="$logoUrl"
    :logo-alt="config('app.name', 'Hub')"
    :logo-width="120"
    :logo-height="40"
    :accent-color="$inkAccent"
>
    <p class="mail-muted" style="margin: 0 0 4px; font-size: 13px; color: #71717a;">
        {{ $dateLabel }}
    </p>
    <h1 class="mail-ink" style="margin: 0 0 18px; font-size: 20px; line-height: 26px; font-weight: 700; color: #18181b;">
        {{ __('Weekly usage report') }}
    </h1>

    <x-mail.card>
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
            <x-mail.detail-row :label="__('Users (total / verified)')" :value="$stats['users_total'].' / '.$stats['users_verified']" />
            <x-mail.detail-row :label="__('New users (7d / 30d)')" :value="$stats['users_new_7d'].' / '.$stats['users_new_30d']" />
            <x-mail.detail-row :label="__('Workspaces (total / with purchase / active 7d)')" :value="$stats['workspaces_total'].' / '.$stats['workspaces_with_purchase'].' / '.$stats['workspaces_active_7d']" />
            <x-mail.detail-row :label="__('Clients')" :value="(string) $stats['clients_total']" />
            <x-mail.detail-row :label="__('Purchases (total / one-time / recurring)')" :value="$stats['purchases_total'].' / '.$stats['purchases_one_time'].' / '.$stats['purchases_recurring']" />
            <x-mail.detail-row :label="__('Payments received (7d)')" :value="(string) $stats['payments_received_7d']" />
            <x-mail.detail-row :label="__('Client reminders sent (7d / 30d)')" :value="$stats['client_reminders_7d'].' / '.$stats['client_reminders_30d']" />
            <x-mail.detail-row :label="__('Bounces / complaints (30d)')" :value="$stats['bounces_30d'].' / '.$stats['complaints_30d']" />
            <x-mail.detail-row :label="__('Owner digests sent (7d)')" :value="(string) $stats['digests_7d']" />
            <x-mail.detail-row :label="__('Feedback: new bugs / new feature requests (7d)')" :value="$stats['feedback_bugs_7d'].' / '.$stats['feedback_features_7d']" />
        </table>
    </x-mail.card>

    <div style="margin-top: 20px;">
        <x-mail.button
            :href="route('admin.feedback')"
            :label="__('Open feedback inbox')"
            :accent-color="$inkAccent"
            text-color="#ffffff"
        />
    </div>

    <x-slot:footer>
        {{ __('Aggregate counts only. Sent to HUB_ADMIN_EMAIL.') }}
    </x-slot:footer>
</x-mail.layout>
