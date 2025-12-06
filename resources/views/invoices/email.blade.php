<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $invoice->prefix }}-{{ $invoice->number }}</title>
</head>

<body style="font-family: Arial, sans-serif; line-height: 1.6; color: #333;">
    <div style="max-width: 600px; margin: 0 auto; padding: 20px;">
        <h2 style="color: #111;">Invoice {{ $invoice->prefix }}-{{ $invoice->number }}</h2>

        <p>Dear {{ $invoice->website->client->name }},</p>

        <p>Please find your invoice details below:</p>

        <div style="background: #f9fafb; padding: 20px; border-radius: 8px; margin: 20px 0;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="padding: 8px 0;"><strong>Invoice Number:</strong></td>
                    <td style="padding: 8px 0;">{{ $invoice->prefix }}-{{ $invoice->number }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0;"><strong>Website:</strong></td>
                    <td style="padding: 8px 0;">{{ $invoice->website->domain }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0;"><strong>Type:</strong></td>
                    <td style="padding: 8px 0;">{{ ucfirst($invoice->type) }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0;"><strong>Currency:</strong></td>
                    <td style="padding: 8px 0;">{{ $invoice->currency }}</td>
                </tr>
                @if ($invoice->due_date)
                    <tr>
                        <td style="padding: 8px 0;"><strong>Due Date:</strong></td>
                        <td style="padding: 8px 0;">{{ $invoice->due_date->format('M d, Y') }}</td>
                    </tr>
                @endif
                <tr>
                    <td style="padding: 8px 0;"><strong>Status:</strong></td>
                    <td style="padding: 8px 0;">
                        <span
                            style="display: inline-block; padding: 4px 8px; border-radius: 4px; background: {{ $invoice->status === 'paid' ? '#d1fae5' : ($invoice->status === 'pending' ? '#fef3c7' : '#fee2e2') }}; color: {{ $invoice->status === 'paid' ? '#065f46' : ($invoice->status === 'pending' ? '#92400e' : '#991b1b') }};">
                            {{ ucfirst($invoice->status) }}
                        </span>
                    </td>
                </tr>
            </table>
        </div>

        <p>Thank you for your business!</p>

        <p style="color: #666; font-size: 14px; margin-top: 40px;">
            This is an automated email from {{ config('app.name') }}.
        </p>
    </div>
</body>

</html>
