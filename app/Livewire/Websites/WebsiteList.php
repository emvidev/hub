<?php

namespace App\Livewire\Websites;

use App\Models\Website;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithPagination;

#[Lazy]
class WebsiteList extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(string $id): void
    {
        $website = Website::findOrFail($id);
        $website->delete();

        session()->flash('warning', 'Website deleted successfully.');
    }

    public function render()
    {
        $websites = Website::query()
            ->with(['owner', 'client'])
            ->when($this->search, fn ($query) => $query->where('domain', 'like', "%{$this->search}%")
                ->orWhereHas('client', fn ($q) => $q->where('name', 'like', "%{$this->search}%")))
            ->latest()
            ->paginate(10);

        return view('livewire.websites.website-list', [
            'websites' => $websites,
            'totalWebsites' => Website::count(),
            'activeWebsites' => Website::where('status', 'active')->count(),
            'inactiveWebsites' => Website::where('status', 'inactive')->count(),
            'suspendedWebsites' => Website::where('status', 'suspended')->count(),
        ]);
    }
}
