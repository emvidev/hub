<?php

namespace Database\Factories;

use App\Models\Feedback;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feedback>
 */
class FeedbackFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'user_id' => User::factory(),
            'type' => Feedback::TYPE_BUG,
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'status' => Feedback::STATUS_NEW,
            'page_url' => '/dashboard',
            'user_agent' => 'Mozilla/5.0',
            'app_version' => null,
            'feature_consent_accepted_at' => null,
            'feature_consent_version' => null,
            'admin_note' => null,
            'duplicate_of_id' => null,
            'status_changed_at' => null,
        ];
    }

    public function feature(): static
    {
        return $this->state(fn (): array => [
            'type' => Feedback::TYPE_FEATURE,
            'feature_consent_accepted_at' => now(),
            'feature_consent_version' => config('hub.feedback.feature_consent.version', '2026-12-feature-v1'),
        ]);
    }
}
