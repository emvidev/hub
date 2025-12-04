<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ClientForm extends Component
{
    public ?Client $client = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|email|max:255')]
    public string $email = '';

    #[Validate('nullable|string|max:50')]
    public string $phone = '';

    #[Validate('nullable|string')]
    public string $address = '';

    public function mount(?Client $client = null): void
    {
        if ($client && $client->exists) {
            $this->client = $client;
            $this->name = $client->name;
            $this->email = $client->email ?? '';
            $this->phone = $client->phone ?? '';
            $this->address = $client->address ?? '';
        }
    }

    public function save(): void
    {
        $validated = $this->validate();

        if ($this->client) {
            $this->client->update($validated);
            session()->flash('success', 'Client updated successfully.');
        } else {
            Client::create($validated);
            session()->flash('success', 'Client created successfully.');
        }

        $this->redirect(route('clients.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.clients.client-form');
    }
}
