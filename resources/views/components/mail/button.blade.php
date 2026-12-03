@props([
    'href',
    'label',
    'accentColor' => '#18181b',
    'textColor' => '#ffffff',
])
@php
    $isInk = strtolower($accentColor) === '#18181b';
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="mail-btn-table" style="margin: 0;">
    <tr>
        <td align="center" class="{{ $isInk ? 'mail-btn-ink' : '' }}" style="border-radius: 8px; background-color: {{ $accentColor }};">
            <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="mail-btn-link {{ $isInk ? 'mail-btn-ink-link' : '' }}" style="display: inline-block; min-height: 48px; line-height: 48px; padding: 0 24px; font-size: 15px; font-weight: 600; color: {{ $textColor }}; text-decoration: none; border-radius: 8px;">
                {{ $label }}
            </a>
        </td>
    </tr>
</table>
