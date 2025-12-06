<?php

namespace Database\Factories;

use App\Models\Website;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prefix' => fake()->randomElement(['INV', 'BILL', 'REC']),
            'number' => fake()->unique()->numerify('######'),
            'currency' => fake()->randomElement(['USD', 'EUR', 'GBP']),
            'website_id' => Website::factory(),
            'type' => fake()->randomElement(['recurring', 'one-time', 'deposit']),
            'due_date' => fake()->dateTimeBetween('now', '+60 days'),
            'client_meta' => fake()->boolean(60) ? [
                'billing_name' => fake()->name(),
                'billing_email' => fake()->safeEmail(),
                'billing_address' => fake()->address(),
            ] : null,
            'status' => fake()->randomElement(['draft', 'pending', 'paid', 'overdue', 'cancelled']),
        ];
    }
}
