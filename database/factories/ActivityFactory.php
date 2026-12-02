<?php

namespace Database\Factories;

use App\Models\Activity;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'subject_type' => Purchase::class,
            'subject_id' => Purchase::factory(),
            'actor_id' => User::factory(),
            'event' => 'purchase.created',
            'properties' => [],
            'created_at' => now(),
        ];
    }
}
