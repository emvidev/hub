@props([
    'label',
    'value',
])
<tr>
    <td class="mail-muted mail-divider" style="padding: 7px 12px 7px 0; min-width: 96px; white-space: nowrap; font-size: 13px; line-height: 18px; color: #71717a; border-top: 1px solid #f4f4f5;">
        {{ $label }}
    </td>
    <td align="right" class="mail-ink mail-divider" style="padding: 7px 0; font-size: 13px; line-height: 18px; font-weight: 600; color: #18181b; text-align: right; border-top: 1px solid #f4f4f5; font-variant-numeric: tabular-nums;">
        {{ $value }}
    </td>
</tr>
