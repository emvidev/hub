<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use Livewire\Component;

class ClientDetail extends Component
{
    public Client $client;

    public function mount(Client $client): void
    {
        $this->client = $client->load([
            'websites.services',
            'websites.invoices',
            'websites.owner',
        ]);
    }

    public function render()
    {
        $websites = $this->client->websites()->with(['owner', 'services'])->latest()->get();
        $services = $this->client->websites()
            ->with('services')
            ->get()
            ->pluck('services')
            ->flatten()
            ->unique('id');

        $invoices = \App\Models\Invoice::query()
            ->whereIn('website_id', $this->client->websites->pluck('id'))
            ->with('website')
            ->latest()
            ->get();

        $plans = \App\Models\Plan::query()
            ->whereIn('service_id', $services->pluck('id'))
            ->with('service')
            ->latest()
            ->get();

        return view('livewire.clients.client-detail', [
            'websites' => $websites,
            'services' => $services,
            'plans' => $plans,
            'invoices' => $invoices,
        ]);
    }
}
