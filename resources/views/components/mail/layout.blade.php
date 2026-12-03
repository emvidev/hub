@props([
    'workspaceName',
    'preheader' => '',
    'logoUrl' => null,
    'logoAlt' => null,
    'logoWidth' => null,
    'logoHeight' => 48,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $workspaceName }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f4f4f5; color: #18181b; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased;">
@if ($preheader !== '')
<div style="display: none; font-size: 1px; color: #f4f4f5; line-height: 1px; max-height: 0px; max-width: 0px; opacity: 0; overflow: hidden; mso-hide: all;">
    {{ $preheader }}
</div>
@endif
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f4f4f5; padding: 24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="max-width: 600px; width: 100%; background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 10px; overflow: hidden;">
                <tr>
                    <td style="padding: 20px 28px; border-bottom: 1px solid #e4e4e7;">
                        @if ($logoUrl)
                            <img src="{{ $logoUrl }}" alt="{{ $logoAlt ?: $workspaceName }}" @if ($logoWidth) width="{{ $logoWidth }}" @endif height="{{ $logoHeight }}" style="display: block; max-height: {{ $logoHeight }}px; width: {{ $logoWidth ? $logoWidth.'px' : 'auto' }}; height: {{ $logoWidth ? $logoHeight.'px' : 'auto' }}; border: 0;" />
                        @else
                            <span style="font-size: 16px; font-weight: 700; color: #18181b;">{{ $workspaceName }}</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding: 24px 28px; font-size: 15px; line-height: 1.6; color: #18181b;">
                        {{ $slot }}
                    </td>
                </tr>
                @isset($footer)
                <tr>
                    <td style="padding: 16px 28px; border-top: 1px solid #e4e4e7; background-color: #fafafa; font-size: 12px; line-height: 1.5; color: #71717a;">
                        {{ $footer }}
                    </td>
                </tr>
                @endisset
            </table>
        </td>
    </tr>
</table>
</body>
</html>
