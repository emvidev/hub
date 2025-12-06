<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithPagination;

#[Lazy]
class ClientList extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(string $id): void
    {
        $client = Client::findOrFail($id);
        $client->delete();

        session()->flash('warning', 'Client deleted successfully.');
    }

    public function render()
    {
        $clients = Client::query()
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%"))
            ->latest()
            ->paginate(10);

        return view('livewire.clients.client-list', [
            'clients' => $clients,
            'totalClients' => Client::count(),
            'activeClients' => Client::whereNotNull('email')->count(),
            'withPhone' => Client::whereNotNull('phone')->count(),
            'withAddress' => Client::whereNotNull('address')->count(),
        ]);
    }
}
