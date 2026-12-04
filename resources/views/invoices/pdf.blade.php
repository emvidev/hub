@php
    use App\Models\InvoiceSettings;
    use App\Models\Workspace;
    use App\Support\Currency;

    $rawAccent = is_string($snapshot['brand_color'] ?? null) ? $snapshot['brand_color'] : '';
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $rawAccent) === 1
        ? strtolower($rawAccent)
        : Workspace::INK_ACCENT;
    $accentText = Workspace::contrastTextForHex($accent);
    $accentMutedText = $accentText === '#ffffff' ? '#e4e4e7' : '#3f3f46';

    $rgb = sscanf($accent, '#%02x%02x%02x');
    $tintR = (int) round((($rgb[0] ?? 24) * 0.08) + (255 * 0.92));
    $tintG = (int) round((($rgb[1] ?? 24) * 0.08) + (255 * 0.92));
    $tintB = (int) round((($rgb[2] ?? 27) * 0.08) + (255 * 0.92));
    $accentTint = sprintf('#%02x%02x%02x', $tintR, $tintG, $tintB);

    $amountFormatted = Currency::format((int) ($snapshot['amount_minor'] ?? 0), (string) ($snapshot['currency'] ?? 'USD'));
    $paymentInstructions = is_string($snapshot['payment_instructions'] ?? null) && trim($snapshot['payment_instructions']) !== ''
        ? trim($snapshot['payment_instructions'])
        : null;
    $paymentLink = is_string($snapshot['payment_link'] ?? null) && trim($snapshot['payment_link']) !== ''
        ? trim($snapshot['payment_link'])
        : null;
    $hasPaymentDetails = $paymentInstructions !== null || $paymentLink !== null;
    $businessName = (string) ($snapshot['business_name'] ?? '');
    $contactEmail = is_string($snapshot['contact_email'] ?? null) && trim($snapshot['contact_email']) !== ''
        ? trim($snapshot['contact_email'])
        : null;

    $resolvedTemplate = in_array($template ?? null, InvoiceSettings::TEMPLATES, true)
        ? $template
        : InvoiceSettings::TEMPLATE_PAYMENT_FIRST;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Invoice') }} {{ $number }}</title>
    <style>
        @page {
            margin: 34px 40px;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-weight: normal;
            font-size: 11px;
            line-height: 1.45;
            color: #18181b;
            margin: 0;
            padding: 0;
        }
        strong, b, th, h1, h2, .bold {
            font-family: 'DejaVu Sans', sans-serif;
            font-weight: bold;
        }
        .muted {
            color: #52525b;
            font-size: 10px;
            line-height: 1.45;
        }
        .label {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #71717a;
            margin: 0 0 4px 0;
        }
        .logo {
            max-height: 38px;
            max-width: 150px;
            margin-bottom: 8px;
        }
        .sample-badge {
            display: inline-block;
            border: 1px solid #d97706;
            color: #b45309;
            background-color: #fef3c7;
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 0.08em;
            padding: 1px 6px;
            border-radius: 3px;
            margin-bottom: 6px;
        }
        .footer-note {
            margin-top: 16px;
            font-size: 10.5px;
            color: #3f3f46;
        }
        .disclaimer {
            margin-top: 16px;
            padding-top: 10px;
            border-top: 1px solid #e4e4e7;
            font-size: 9px;
            color: #71717a;
        }
    </style>
</head>
<body data-template="{{ $resolvedTemplate }}">
    @include('invoices.styles.' . $resolvedTemplate)
</body>
</html>
