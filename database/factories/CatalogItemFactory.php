<?php

namespace Database\Factories;

use App\Models\CatalogItem;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogItem>
 */
class CatalogItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'default_price_minor' => fake()->numberBetween(10000, 250000),
            'default_type' => 'one_time',
            'default_frequency' => null,
            'archived_at' => null,
        ];
    }

    public function recurring(string $frequency = 'monthly'): static
    {
        return $this->state(fn (): array => [
            'default_type' => 'recurring',
            'default_frequency' => $frequency,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
