<?php

namespace App\Livewire\Plans;

use App\Models\Plan;
use App\Models\Service;
use Livewire\Attributes\Validate;
use Livewire\Component;

class PlanForm extends Component
{
    public ?Plan $plan = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('required|exists:services,id')]
    public string $service_id = '';

    #[Validate('required|numeric|min:0')]
    public string $price = '0.00';

    #[Validate('required|in:monthly,yearly,one-time')]
    public string $billing_cycle = 'monthly';

    #[Validate('boolean')]
    public bool $is_active = true;

    public function mount(?Plan $plan = null): void
    {
        if ($plan && $plan->exists) {
            $this->plan = $plan;
            $this->name = $plan->name;
            $this->service_id = $plan->service_id;
            $this->price = $plan->price;
            $this->billing_cycle = $plan->billing_cycle;
            $this->is_active = $plan->is_active;
        }
    }

    public function save(): void
    {
        $validated = $this->validate();

        if ($this->plan) {
            $this->plan->update($validated);
            session()->flash('success', 'Plan updated successfully.');
        } else {
            Plan::create($validated);
            session()->flash('success', 'Plan created successfully.');
        }

        $this->redirect(route('plans.index'), navigate: true);
    }

    public function render()
    {
        $services = Service::all();

        return view('livewire.plans.plan-form', compact('services'));
    }
}
