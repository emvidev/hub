<?php

namespace App\Services;

use App\Models\Invoice;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InvoiceService
{
    /**
     * Get the invoice prefix
     */
    public function getPrefix(): string
    {
        return 'INV';
    }

    /**
     * Get the next invoice number
     */
    public function getNextInvoiceNumber(): string
    {
        $lastInvoice = Invoice::where('prefix', $this->getPrefix())
            ->orderBy('number', 'desc')
            ->first();

        if (! $lastInvoice) {
            return '0001';
        }

        $nextNumber = intval($lastInvoice->number) + 1;

        return str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get default currency
     */
    public function getDefaultCurrency(): string
    {
        return 'IDR';
    }

    /**
     * Generate invoice HTML for preview or email
     */
    public function generateInvoiceHtml(Invoice $invoice): string
    {
        $invoice->load(['website.client', 'website.owner']);

        return view('invoices.template', compact('invoice'))->render();
    }

    /**
     * Generate preview HTML for unsaved invoice data
     */
    public function generatePreviewHtml(array $data): string
    {
        // Create a temporary invoice object for preview
        $invoice = new Invoice($data);

        if (isset($data['website_id'])) {
            $invoice->website_id = $data['website_id'];
            $invoice->load(['website.client', 'website.owner']);
        }

        return view('invoices.template', compact('invoice'))->render();
    }

    /**
     * Send invoice via email to client
     */
    public function sendInvoiceEmail(Invoice $invoice): bool
    {
        $invoice->load(['website.client', 'website.owner']);

        $client = $invoice->website->client;

        if (! $client->email) {
            return false;
        }

        try {
            Mail::send('invoices.email', ['invoice' => $invoice], function ($message) use ($invoice, $client) {
                $message->to($client->email, $client->name)
                    ->subject("Invoice {$invoice->prefix}-{$invoice->number}");
            });

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send invoice email: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Generate invoice preview data
     */
    public function getInvoicePreviewData(Invoice $invoice): array
    {
        $invoice->load(['website.client', 'website.owner']);

        return [
            'invoice' => $invoice,
            'client' => $invoice->website->client,
            'website' => $invoice->website,
            'owner' => $invoice->website->owner,
            'invoice_number' => "{$invoice->prefix}-{$invoice->number}",
            'formatted_due_date' => $invoice->due_date?->format('M d, Y'),
            'status_class' => $this->getStatusClass($invoice->status),
        ];
    }

    /**
     * Get CSS class for invoice status
     */
    private function getStatusClass(string $status): string
    {
        return match ($status) {
            'paid' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
            'pending' => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
            'overdue' => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
            default => 'bg-zinc-100 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200',
        };
    }

    /**
     * Mark invoice as sent
     */
    public function markAsSent(Invoice $invoice): void
    {
        // You could add a sent_at timestamp field to track when invoices were sent
        // For now, we'll just log it
        Log::info("Invoice {$invoice->prefix}-{$invoice->number} was sent to {$invoice->website->client->email}");
    }

    /**
     * Calculate invoice total (placeholder for future enhancement)
     */
    public function calculateTotal(Invoice $invoice): float
    {
        // This is a placeholder - you would implement actual line item calculation
        // based on your business logic
        return 0.00;
    }
}
