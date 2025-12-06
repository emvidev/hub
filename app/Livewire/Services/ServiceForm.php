<?php

namespace App\Livewire\Services;

use App\Models\Service;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ServiceForm extends Component
{
    public ?Service $service = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|string|max:100')]
    public string $service_category = '';

    #[Validate('required|string|max:50')]
    public string $type = '';

    public function mount(?Service $service = null): void
    {
        if ($service && $service->exists) {
            $this->service = $service;
            $this->name = $service->name;
            $this->service_category = $service->service_category;
            $this->type = $service->type;
        }
    }

    public function save(): void
    {
        $validated = $this->validate();

        if ($this->service) {
            $this->service->update($validated);
            session()->flash('success', 'Service updated successfully.');
        } else {
            Service::create($validated);
            session()->flash('success', 'Service created successfully.');
        }

        $this->redirect(route('services.index'), navigate: true);
    }

    public function render()
    {
        return view('livewire.services.service-form');
    }
}
