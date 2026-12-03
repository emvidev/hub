<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'client_id' => Client::factory(),
            'catalog_item_id' => null,
            'title' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'type' => 'one_time',
            'payment_terms' => Purchase::TERMS_FULL,
            'amount_minor' => 50000,
            'currency' => 'USD',
            'status' => 'active',
            'work_status' => 'not_started',
            'deadline' => null,
            'frequency' => null,
            'anchor_date' => null,
            'end_date' => null,
            'paused_at' => null,
            'resumed_at' => null,
            'cancelled_at' => null,
            'client_reminders_enabled' => true,
            'internal_notes' => null,
            'created_by' => User::factory(),
        ];
    }

    public function recurring(string $frequency = 'monthly'): static
    {
        return $this->state(fn (): array => [
            'type' => 'recurring',
            'payment_terms' => null,
            'work_status' => null,
            'frequency' => $frequency,
            'anchor_date' => now()->toDateString(),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (): array => [
            'status' => 'paused',
            'paused_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
    }
}
