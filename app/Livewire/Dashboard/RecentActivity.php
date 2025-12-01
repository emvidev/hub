<?php

namespace App\Livewire\Dashboard;

use Livewire\Attributes\Lazy;
use Livewire\Component;

#[Lazy]
class RecentActivity extends Component
{
    public array $activities = [];

    public function mount(): void
    {
        // Placeholder activity data
        $this->activities = [
            ['user' => 'John Doe', 'action' => 'Created a new project', 'time' => '2 minutes ago'],
            ['user' => 'Jane Smith', 'action' => 'Updated user settings', 'time' => '1 hour ago'],
            ['user' => 'Bob Johnson', 'action' => 'Uploaded 5 files', 'time' => '3 hours ago'],
            ['user' => 'Alice Williams', 'action' => 'Completed a task', 'time' => '5 hours ago'],
        ];
    }

    public function render()
    {
        return view('livewire.dashboard.recent-activity');
    }
}
