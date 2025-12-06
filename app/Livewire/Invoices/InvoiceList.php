<?php

namespace App\Livewire\Invoices;

use App\Models\Invoice;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithPagination;

#[Lazy]
class InvoiceList extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(string $id): void
    {
        $invoice = Invoice::findOrFail($id);
        $invoice->delete();

        session()->flash('warning', 'Invoice deleted successfully.');
    }

    public function render()
    {
        $invoices = Invoice::query()
            ->with('website')
            ->when($this->search, fn ($query) => $query->where('number', 'like', "%{$this->search}%")
                ->orWhere('prefix', 'like', "%{$this->search}%")
                ->orWhereHas('website', fn ($q) => $q->where('domain', 'like', "%{$this->search}%")))
            ->latest()
            ->paginate(10);

        return view('livewire.invoices.invoice-list', [
            'invoices' => $invoices,
            'totalInvoices' => Invoice::count(),
            'paidInvoices' => Invoice::where('status', 'paid')->count(),
            'pendingInvoices' => Invoice::where('status', 'pending')->count(),
            'overdueInvoices' => Invoice::where('status', 'overdue')->count(),
        ]);
    }
}
