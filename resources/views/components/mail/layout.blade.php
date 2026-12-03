@props([
    'workspaceName',
    'preheader' => '',
    'logoUrl' => null,
    'logoAlt' => null,
    'logoWidth' => null,
    'logoHeight' => 48,
    'accentColor' => '#18181b',
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $workspaceName }}</title>
    <style>
        @media only screen and (max-width: 480px) {
            .mail-outer { padding: 16px 8px !important; }
            .mail-header { padding: 20px !important; }
            .mail-body { padding: 20px !important; }
            .mail-btn-table { width: 100% !important; }
            .mail-btn-link { display: block !important; width: 100% !important; box-sizing: border-box !important; text-align: center !important; }
            .mail-kpi-col { display: block !important; width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; padding-bottom: 12px !important; }
        }
        @media (prefers-color-scheme: dark) {
            body, .mail-outer { background-color: #0d0e12 !important; color: #f4f4f5 !important; }
            .mail-card { background-color: #16181d !important; border-color: #27272a !important; }
            .mail-header { border-bottom-color: #27272a !important; }
            .mail-body, .mail-ink { color: #f4f4f5 !important; }
            .mail-muted { color: #a1a1aa !important; }
            .mail-inner-card { background-color: #1c1f26 !important; border-color: #27272a !important; }
            .mail-tinted-panel { background-color: #1c1f26 !important; border-color: #27272a !important; }
            .mail-divider { border-color: #27272a !important; }
            .mail-pill-upcoming { background-color: #1e1b4b !important; color: #c7d2fe !important; }
            .mail-pill-due_today { background-color: #451a03 !important; color: #fde68a !important; }
            .mail-pill-overdue { background-color: #450a0a !important; color: #fecaca !important; }
            .mail-pill-received { background-color: #052e16 !important; color: #bbf7d0 !important; }
            .mail-pill-neutral { background-color: #27272a !important; color: #d4d4d8 !important; }
            .mail-btn-ink { background-color: #f8f8f6 !important; }
            .mail-btn-ink-link { color: #18181b !important; }
            .mail-logo-badge { background-color: #ffffff !important; border-radius: 8px !important; padding: 6px 10px !important; display: inline-block !important; }
        }
        [data-ogsc] body, [data-ogsc] .mail-outer { background-color: #0d0e12 !important; color: #f4f4f5 !important; }
        [data-ogsc] .mail-card { background-color: #16181d !important; border-color: #27272a !important; }
        [data-ogsc] .mail-header { border-bottom-color: #27272a !important; }
        [data-ogsc] .mail-body, [data-ogsc] .mail-ink { color: #f4f4f5 !important; }
        [data-ogsc] .mail-muted { color: #a1a1aa !important; }
        [data-ogsc] .mail-inner-card, [data-ogsc] .mail-tinted-panel { background-color: #1c1f26 !important; border-color: #27272a !important; }
        [data-ogsc] .mail-divider { border-color: #27272a !important; }
    </style>
</head>
<body class="mail-outer" style="margin: 0; padding: 0; background-color: #f4f4f5; color: #18181b; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased;">
@if ($preheader !== '')
<div style="display: none; font-size: 1px; color: #f4f4f5; line-height: 1px; max-height: 0px; max-width: 0px; opacity: 0; overflow: hidden; mso-hide: all;">
    {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
</div>
@endif
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-outer" style="background-color: #f4f4f5; padding: 28px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" class="mail-card" style="max-width: 600px; width: 100%; background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 12px; overflow: hidden;">
                <tr>
                    <td style="background-color: {{ $accentColor }}; height: 4px; line-height: 4px; font-size: 0;">&nbsp;</td>
                </tr>
                <tr>
                    <td class="mail-header" style="padding: 24px 32px; border-bottom: 1px solid #f4f4f5;">
                        @if ($logoUrl)
                            <span class="mail-logo-badge" style="display: inline-block;">
                                <img src="{{ $logoUrl }}" alt="{{ $logoAlt ?: $workspaceName }}" @if ($logoWidth) width="{{ $logoWidth }}" @endif height="{{ $logoHeight }}" style="display: block; max-height: {{ $logoHeight }}px; width: {{ $logoWidth ? $logoWidth.'px' : 'auto' }}; height: {{ $logoWidth ? $logoHeight.'px' : 'auto' }}; border: 0;" />
                            </span>
                        @else
                            <span class="mail-ink" style="font-size: 17px; font-weight: 700; letter-spacing: -0.01em; color: #18181b;">{{ $workspaceName }}</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="mail-body" style="padding: 32px; font-size: 15px; line-height: 24px; color: #18181b;">
                        {{ $slot }}
                    </td>
                </tr>
            </table>
            @isset($footer)
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width: 600px; width: 100%;">
                    <tr>
                        <td align="center" class="mail-muted" style="padding: 20px 16px 8px; font-size: 12px; line-height: 18px; color: #71717a; text-align: center;">
                            {{ $footer }}
                        </td>
                    </tr>
                </table>
            @endisset
        </td>
    </tr>
</table>
</body>
</html>
