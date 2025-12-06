<?php

namespace App\Livewire\Plans;

use App\Models\Plan;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithPagination;

#[Lazy]
class PlanList extends Component
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function delete(string $id): void
    {
        $plan = Plan::findOrFail($id);
        $plan->delete();

        session()->flash('warning', 'Plan deleted successfully.');
    }

    public function render()
    {
        $plans = Plan::query()
            ->with('service')
            ->when($this->search, fn ($query) => $query->where('name', 'like', "%{$this->search}%")
                ->orWhere('billing_cycle', 'like', "%{$this->search}%"))
            ->latest()
            ->paginate(10);

        return view('livewire.plans.plan-list', [
            'plans' => $plans,
            'totalPlans' => Plan::count(),
            'activePlans' => Plan::where('is_active', true)->count(),
            'monthlyPlans' => Plan::where('billing_cycle', 'monthly')->count(),
            'annualPlans' => Plan::where('billing_cycle', 'annually')->count(),
        ]);
    }
}
