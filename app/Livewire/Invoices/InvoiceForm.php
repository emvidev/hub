<?php

namespace App\Livewire\Invoices;

use App\Models\Invoice;
use App\Models\Website;
use App\Services\InvoiceService;
use Livewire\Attributes\Validate;
use Livewire\Component;

class InvoiceForm extends Component
{
    public ?Invoice $invoice = null;

    public ?string $previewHtml = null;

    #[Validate('required|exists:websites,id')]
    public string $website_id = '';

    #[Validate('required|in:service,product,subscription')]
    public string $type = 'service';

    #[Validate('required|in:pending,paid,overdue')]
    public string $status = 'pending';

    #[Validate('nullable|date')]
    public ?string $due_date = null;

    public function mount(?Invoice $invoice, InvoiceService $invoiceService): void
    {
        if ($invoice && $invoice->exists) {
            $this->invoice = $invoice;
            $this->website_id = $invoice->website_id;
            $this->type = $invoice->type;
            $this->status = $invoice->status;
            $this->due_date = $invoice->due_date ? $invoice->due_date->toDateString() : null;
        }
    }

    public function updated($property): void
    {
        // Generate preview whenever form data changes
        if (in_array($property, ['website_id', 'type', 'status', 'due_date'])) {
            $this->generatePreview();
        }
    }

    public function generatePreview(): void
    {
        if (! $this->website_id) {
            $this->previewHtml = null;

            return;
        }

        $invoiceService = app(InvoiceService::class);

        $data = [
            'prefix' => $invoiceService->getPrefix(),
            'number' => $this->invoice ? $this->invoice->number : $invoiceService->getNextInvoiceNumber(),
            'currency' => $invoiceService->getDefaultCurrency(),
            'website_id' => $this->website_id,
            'type' => $this->type,
            'status' => $this->status,
            'due_date' => $this->due_date,
        ];

        $this->previewHtml = $invoiceService->generatePreviewHtml($data);
    }

    public function save(InvoiceService $invoiceService): void
    {
        $validated = $this->validate();

        if ($this->invoice) {
            $this->invoice->update($validated);
            session()->flash('success', 'Invoice updated successfully.');
            $this->redirect(route('invoices.show', $this->invoice), navigate: true);
        } else {
            $validated['prefix'] = $invoiceService->getPrefix();
            $validated['number'] = $invoiceService->getNextInvoiceNumber();
            $validated['currency'] = $invoiceService->getDefaultCurrency();

            $newInvoice = Invoice::create($validated);
            session()->flash('success', 'Invoice created successfully.');
            $this->redirect(route('invoices.show', $newInvoice), navigate: true);
        }
    }

    public function render()
    {
        $websites = Website::with('client')->get();

        return view('livewire.invoices.invoice-form', compact('websites'));
    }
}
