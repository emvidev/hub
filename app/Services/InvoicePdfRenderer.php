<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class InvoicePdfRenderer
{
    public function __construct(
        private readonly InvoiceNumberAllocator $allocator,
        private readonly PlanEntitlements $entitlements,
    ) {}

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing('workspace');
        /** @var array<string, mixed> $snapshot */
        $snapshot = $invoice->snapshot;
        $template = $this->resolveTemplate(is_string($snapshot['template'] ?? null) ? $snapshot['template'] : null);
        $showHubBranding = array_key_exists('hub_branding', $snapshot)
            ? (bool) $snapshot['hub_branding']
            : $this->entitlements->showsHubBranding($invoice->workspace);

        return $this->renderView([
            'template' => $template,
            'number' => $invoice->number,
            'issuedOn' => $invoice->issued_on->format('M j, Y'),
            'dueDate' => $invoice->due_date?->format('M j, Y'),
            'snapshot' => $snapshot,
            'showHubBranding' => $showHubBranding,
            'logoDataUri' => $this->resolveLogoDataUri(
                is_string($snapshot['logo_path'] ?? null) ? $snapshot['logo_path'] : null,
                (bool) ($snapshot['show_logo'] ?? true),
            ),
            'isSample' => false,
        ]);
    }

    public function renderSample(Workspace $workspace, InvoiceSettings $settings, ?string $templateOverride = null): string
    {
        $today = $workspace->today();
        $amountMinor = $workspace->currency === 'IDR' ? 150000000 : 150000;
        $template = $this->resolveTemplate($templateOverride ?? $settings->template);

        $snapshot = [
            'template' => $template,
            'business_name' => $settings->business_name ?: $workspace->name,
            'business_address' => $settings->business_address,
            'business_phone' => $settings->business_phone,
            'registration_number' => $settings->registration_number,
            'contact_email' => $workspace->contact_email,
            'logo_path' => $workspace->logo_path,
            'show_logo' => $settings->show_logo,
            'brand_color' => $workspace->emailAccentColor(),
            'client_name' => 'Sample Client Co.',
            'client_address' => "123 Demo Street\nJakarta 12345",
            'client_contact_name' => 'Alex Sample',
            'client_email' => 'alex@example.test',
            'purchase_title' => 'Website Care Retainer',
            'line_label' => $today->format('M j').' – '.$today->addMonthNoOverflow()->subDay()->format('M j, Y'),
            'amount_minor' => $amountMinor,
            'currency' => $workspace->currency,
            'payment_instructions' => $workspace->payment_instructions,
            'payment_link' => $workspace->payment_link,
            'footer_note' => $settings->footer_note ?: __('Thank you for your business.'),
        ];

        return $this->renderView([
            'template' => $template,
            'number' => $this->allocator->previewNext($settings, $workspace),
            'issuedOn' => $today->format('M j, Y'),
            'dueDate' => $today->addDays(7)->format('M j, Y'),
            'snapshot' => $snapshot,
            'showHubBranding' => $this->entitlements->showsHubBranding($workspace),
            'logoDataUri' => $this->resolveLogoDataUri($workspace->logo_path, $settings->show_logo),
            'isSample' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderView(array $data): string
    {
        return Pdf::setOption([
            'isFontSubsettingEnabled' => true,
            'defaultFont' => 'DejaVu Sans',
        ])->loadView('invoices.pdf', $data)->setPaper('a4')->output();
    }

    private function resolveTemplate(?string $template): string
    {
        return in_array($template, InvoiceSettings::TEMPLATES, true)
            ? $template
            : InvoiceSettings::TEMPLATE_PAYMENT_FIRST;
    }

    private function resolveLogoDataUri(?string $logoPath, bool $showLogo): ?string
    {
        if (! $showLogo || $logoPath === null || $logoPath === '') {
            return null;
        }

        $disk = (string) config('hub.logo_disk', 'public');
        if (! Storage::disk($disk)->exists($logoPath)) {
            return null;
        }

        $contents = Storage::disk($disk)->get($logoPath);
        if ($contents === null || $contents === '') {
            return null;
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagescale')) {
            $image = @imagecreatefromstring($contents);
            if ($image !== false) {
                $width = imagesx($image);
                $height = imagesy($image);
                $maxWidth = 300;
                $maxHeight = 90;

                if ($width > $maxWidth || $height > $maxHeight) {
                    $scale = min($maxWidth / max(1, $width), $maxHeight / max(1, $height));
                    $targetWidth = max(1, (int) round($width * $scale));
                    $targetHeight = max(1, (int) round($height * $scale));
                    $resized = imagecreatetruecolor($targetWidth, $targetHeight);
                    if ($resized !== false) {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
                        ob_start();
                        imagepng($resized, null, 9);
                        $pngBytes = ob_get_clean();
                        imagedestroy($resized);
                        imagedestroy($image);
                        if (is_string($pngBytes) && $pngBytes !== '') {
                            return 'data:image/png;base64,'.base64_encode($pngBytes);
                        }
                    }
                } else {
                    imagedestroy($image);
                }
            }
        }

        $extension = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}
