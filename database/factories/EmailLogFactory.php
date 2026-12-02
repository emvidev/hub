<?php

namespace Database\Factories;

use App\Models\EmailLog;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EmailLog>
 */
class EmailLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'type' => 'client_due_soon',
            'charge_id' => null,
            'client_id' => null,
            'user_id' => null,
            'recipient_email' => fake()->safeEmail(),
            'dedupe_key' => Str::uuid()->toString(),
            'status' => 'queued',
            'failure_reason' => null,
            'sent_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => 'sent',
            'sent_at' => now(),
        ]);
    }
}
