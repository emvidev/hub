<?php

namespace App\Livewire\Invoices;

use App\Models\Invoice;
use App\Services\InvoiceService;
use Livewire\Component;

class InvoiceDetail extends Component
{
    public Invoice $invoice;

    public bool $showPreview = false;

    public ?string $previewHtml = null;

    public function mount(Invoice $invoice): void
    {
        $this->invoice = $invoice->load(['website.client', 'website.owner']);
    }

    public function togglePreview(InvoiceService $invoiceService): void
    {
        $this->showPreview = ! $this->showPreview;

        if ($this->showPreview && ! $this->previewHtml) {
            $this->previewHtml = $invoiceService->generateInvoiceHtml($this->invoice);
        }
    }

    public function sendInvoice(InvoiceService $invoiceService): void
    {
        if ($invoiceService->sendInvoiceEmail($this->invoice)) {
            $invoiceService->markAsSent($this->invoice);
            session()->flash('success', 'Invoice sent successfully to ' . $this->invoice->website->client->email);
        } else {
            session()->flash('error', 'Failed to send invoice. Please check if the client has a valid email address.');
        }
    }

    public function render()
    {
        return view('livewire.invoices.invoice-detail');
    }
}
