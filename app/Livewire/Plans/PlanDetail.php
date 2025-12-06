<?php

namespace App\Livewire\Plans;

use App\Models\Plan;
use Livewire\Component;

class PlanDetail extends Component
{
    public Plan $plan;

    public function mount(Plan $plan): void
    {
        $this->plan = $plan->load(['service']);
    }

    public function render()
    {
        return view('livewire.plans.plan-detail');
    }
}
