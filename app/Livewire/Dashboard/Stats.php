<?php

namespace App\Livewire\Dashboard;

use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class Stats extends Component
{
    public array $stats = [];

    public function mount(): void
    {
        // Placeholder stats data
        $this->stats = [
            ['title' => 'Total Users', 'value' => '2,543', 'change' => '+12%', 'trend' => 'up'],
            ['title' => 'Revenue', 'value' => '$45,231', 'change' => '+23%', 'trend' => 'up'],
            ['title' => 'Active Projects', 'value' => '128', 'change' => '+5%', 'trend' => 'up'],
        ];
    }

    public function render()
    {
        return view('livewire.dashboard.stats');
    }
}
