<?php

return [
    'support_email' => env('SUPPORT_EMAIL'),
    'admin_email' => env('HUB_ADMIN_EMAIL'),
    'export_disk' => env('HUB_EXPORT_DISK', 'local'),
    'logo_disk' => env('HUB_LOGO_DISK', 'public'),
    'feedback_disk' => env('HUB_FEEDBACK_DISK', 'local'),
    'app_version' => env('HUB_APP_VERSION'),
    'trusted_proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        static fn (string $ip): bool => $ip !== '',
    )),
    'feedback' => [
        'feature_consent' => [
            'version' => '2026-12-feature-v1',
            'text' => "I understand that feature requests are reviewed first and there's no guarantee a request will be built. Whether it's built depends on how useful it is and how many businesses ask for it, and some features may only be available on a paid plan in the future.",
        ],
    ],
];
