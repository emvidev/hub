<?php

namespace Database\Factories;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'currency' => 'USD',
            'timezone' => 'UTC',
            'country_code' => 'US',
            'contact_email' => fake()->companyEmail(),
            'plan' => 'free',
            'client_reminders_enabled' => false,
            'digest_enabled' => true,
        ];
    }

    public function withClientReminders(): static
    {
        return $this->state(fn (): array => ['client_reminders_enabled' => true]);
    }
}
