<?php

namespace App\Livewire\Services;

use App\Models\Service;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithPagination;

#[Lazy]
class ServiceList extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(string $id): void
    {
        $service = Service::findOrFail($id);
        $service->delete();

        session()->flash('warning', 'Service deleted successfully.');
    }

    public function render()
    {
        $services = Service::query()
            ->withCount('plans')
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('service_category', 'like', "%{$this->search}%"))
            ->latest()
            ->paginate(10);

        return view('livewire.services.service-list', [
            'services' => $services,
            'totalServices' => Service::count(),
            'hostingServices' => Service::where('service_category', 'Hosting')->count(),
            'securityServices' => Service::where('service_category', 'Security')->count(),
            'domainServices' => Service::where('service_category', 'Domain')->count(),
        ]);
    }
}
