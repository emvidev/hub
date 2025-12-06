<?php

namespace App\Livewire\Websites;

use App\Models\Website;
use Livewire\Component;

class WebsiteDetail extends Component
{
    public Website $website;

    public function mount(Website $website): void
    {
        $this->website = $website->load(['client', 'owner', 'services', 'invoices']);
    }

    public function render()
    {
        return view('livewire.websites.website-detail');
    }
}
