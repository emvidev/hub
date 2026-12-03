@props([
    'stripeColor' => null,
])
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" class="mail-inner-card" style="background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 10px; overflow: hidden;{{ $stripeColor ? ' border-left: 4px solid '.$stripeColor.';' : '' }}">
    <tr>
        <td style="padding: 20px 22px;">
            {{ $slot }}
        </td>
    </tr>
</table>
