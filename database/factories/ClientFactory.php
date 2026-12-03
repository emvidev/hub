<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'type' => Client::TYPE_BUSINESS,
            'name' => fake()->company(),
            'legal_name' => null,
            'tax_id' => null,
            'address' => fake()->address(),
            'billing_address' => null,
            'contact_name' => fake()->name(),
            'contact_role' => null,
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'notes' => null,
            'reminders_enabled' => true,
            'email_bounced_at' => null,
            'archived_at' => null,
        ];
    }

    public function business(): static
    {
        return $this->state(fn (): array => [
            'type' => Client::TYPE_BUSINESS,
            'name' => fake()->company(),
            'contact_name' => fake()->name(),
        ]);
    }

    public function individual(): static
    {
        return $this->state(fn (): array => [
            'type' => Client::TYPE_INDIVIDUAL,
            'name' => fake()->name(),
            'legal_name' => null,
            'tax_id' => null,
            'billing_address' => null,
            'contact_name' => null,
            'contact_role' => null,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }

    public function bounced(): static
    {
        return $this->state(fn (): array => ['email_bounced_at' => now()]);
    }
}
