<?php

return [
    'support_email' => env('SUPPORT_EMAIL'),
    'admin_email' => env('HUB_ADMIN_EMAIL'),
    'export_disk' => env('HUB_EXPORT_DISK', 'local'),
    'logo_disk' => env('HUB_LOGO_DISK', 'public'),
    'feedback_disk' => env('HUB_FEEDBACK_DISK', 'local'),
    'version' => '1.0.0',
    'app_version' => env('HUB_APP_VERSION'),
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        static fn (string $ip): bool => $ip !== '',
    )),
    'feedback' => [
        'feature_consent' => [
            'version' => '2026-12-feature-v2',
            'text' => 'I understand that feature requests are reviewed before being considered, with no guarantee they will be built. Decisions depend on usefulness and demand, and some features may be part of a paid plan in the future.',
        ],
    ],
    'resend_plan' => [
        'daily_limit' => (int) env('HUB_RESEND_DAILY_LIMIT', 100),
        'monthly_limit' => (int) env('HUB_RESEND_MONTHLY_LIMIT', 3000),
        'domains_limit' => (int) env('HUB_RESEND_DOMAINS_LIMIT', 3),
        'upgrade_cost_idr' => (int) env('HUB_RESEND_PRO_COST_IDR', 330000),
    ],
    'running_costs' => [
        [
            'label' => 'Droplet (DigitalOcean)',
            'idr' => (int) env('HUB_COST_DROPLET_IDR', 297000),
        ],
        [
            'label' => 'Resend',
            'idr' => (int) env('HUB_COST_RESEND_IDR', 0),
        ],
    ],
];
