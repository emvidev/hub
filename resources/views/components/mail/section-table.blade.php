@props([
    'heading',
    'count' => null,
])
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 24px;">
    <tr>
        <td style="padding-bottom: 10px;">
            <span class="mail-ink" style="font-size: 14px; font-weight: 700; color: #18181b;">{{ $heading }}</span>
            @if ($count !== null)
                <span class="mail-pill-neutral" style="display: inline-block; margin-left: 6px; padding: 2px 8px; border-radius: 9999px; background-color: #f4f4f5; color: #52555d; font-size: 11px; font-weight: 600; font-variant-numeric: tabular-nums;">{{ $count }}</span>
            @endif
        </td>
    </tr>
    <tr>
        <td>
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 10px;">
                {{ $slot }}
            </table>
        </td>
    </tr>
</table>
