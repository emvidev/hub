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
    ) {}

    public function render(Invoice $invoice): string
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = $invoice->snapshot;

        return Pdf::loadView('invoices.pdf', [
            'number' => $invoice->number,
            'issuedOn' => $invoice->issued_on->format('M j, Y'),
            'dueDate' => $invoice->due_date?->format('M j, Y'),
            'snapshot' => $snapshot,
            'logoDataUri' => $this->resolveLogoDataUri(
                is_string($snapshot['logo_path'] ?? null) ? $snapshot['logo_path'] : null,
                (bool) ($snapshot['show_logo'] ?? true),
            ),
            'isSample' => false,
        ])->setPaper('a4')->output();
    }

    public function renderSample(Workspace $workspace, InvoiceSettings $settings): string
    {
        $today = $workspace->today();
        $amountMinor = $workspace->currency === 'IDR' ? 150000000 : 150000;

        $snapshot = [
            'business_name' => $settings->business_name ?: $workspace->name,
            'business_address' => $settings->business_address,
            'business_phone' => $settings->business_phone,
            'registration_number' => $settings->registration_number,
            'logo_path' => $workspace->logo_path,
            'show_logo' => $settings->show_logo,
            'brand_color' => $workspace->brand_color ?: Workspace::INK_ACCENT,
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

        return Pdf::loadView('invoices.pdf', [
            'number' => $this->allocator->previewNext($settings, $workspace),
            'issuedOn' => $today->format('M j, Y'),
            'dueDate' => $today->addDays(7)->format('M j, Y'),
            'snapshot' => $snapshot,
            'logoDataUri' => $this->resolveLogoDataUri($workspace->logo_path, $settings->show_logo),
            'isSample' => true,
        ])->setPaper('a4')->output();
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
