<?php

namespace App\Livewire\Services;

use App\Models\Service;
use Livewire\Component;

class ServiceDetail extends Component
{
    public Service $service;

    public function mount(Service $service): void
    {
        $this->service = $service->load(['plans', 'websites.client']);
    }

    public function render()
    {
        return view('livewire.services.service-detail');
    }
}
