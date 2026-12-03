<?php

namespace Database\Factories;

use App\Models\Charge;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Charge>
 */
class ChargeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'purchase_id' => Purchase::factory(),
            'sequence' => 0,
            'kind' => Charge::KIND_FULL,
            'amount_minor' => 50000,
            'currency' => 'USD',
            'due_date' => now()->addDays(14)->toDateString(),
            'period_start' => null,
            'period_end' => null,
            'paid_at' => null,
            'paid_by' => null,
            'voided_at' => null,
            'notes' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (): array => [
            'paid_at' => now(),
            'paid_by' => User::factory(),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'due_date' => now()->subDays(5)->toDateString(),
            'paid_at' => null,
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'voided_at' => now(),
        ]);
    }
}
