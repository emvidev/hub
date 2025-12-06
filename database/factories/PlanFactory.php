<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $billingCycles = ['monthly', 'quarterly', 'semi-annually', 'annually', 'biennially'];
        $names = ['Starter', 'Professional', 'Business', 'Enterprise', 'Premium'];

        return [
            'name' => fake()->randomElement($names).' Plan',
            'price' => fake()->randomFloat(2, 9.99, 299.99),
            'billing_cycle' => fake()->randomElement($billingCycles),
            'service_id' => Service::factory(),
            'is_active' => fake()->boolean(90),
            'options' => fake()->boolean(70) ? [
                'disk_space' => fake()->randomElement(['10GB', '50GB', '100GB', 'Unlimited']),
                'bandwidth' => fake()->randomElement(['100GB', '500GB', '1TB', 'Unlimited']),
                'email_accounts' => fake()->randomElement([5, 10, 25, 50, 'Unlimited']),
            ] : null,
        ];
    }
}
