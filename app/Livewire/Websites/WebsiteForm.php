<?php

namespace App\Livewire\Websites;

use App\Models\Client;
use App\Models\User;
use App\Models\Website;
use Livewire\Attributes\Validate;
use Livewire\Component;

class WebsiteForm extends Component
{
    public ?Website $website = null;

    #[Validate('required|string|max:255')]
    public string $domain = '';

    #[Validate('required|exists:clients,id')]
    public string $client_id = '';

    #[Validate('required|exists:users,id')]
    public string $owner_id = '';

    #[Validate('required|in:active,inactive,suspended')]
    public string $status = 'active';

    public function mount(?Website $website = null): void
    {
        if ($website && $website->exists) {
            $this->website = $website;
            $this->domain = $website->domain;
            $this->client_id = $website->client_id;
            $this->owner_id = $website->owner_id;
            $this->status = $website->status;
        }
    }

    public function save(): void
    {
        $validated = $this->validate();

        if ($this->website) {
            $this->website->update($validated);
            session()->flash('success', 'Website updated successfully.');
        } else {
            Website::create($validated);
            session()->flash('success', 'Website created successfully.');
        }

        $this->redirect(route('websites.index'), navigate: true);
    }

    public function render()
    {
        $clients = Client::all();
        $users = User::all();

        return view('livewire.websites.website-form', compact('clients', 'users'));
    }
}
