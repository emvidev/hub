<?php

namespace Database\Factories;

use App\Models\Feedback;
use App\Models\FeedbackAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeedbackAttachment>
 */
class FeedbackAttachmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'feedback_id' => Feedback::factory(),
            'disk' => config('hub.feedback_disk', 'local'),
            'path' => 'feedback/1/1/screenshot.png',
            'original_name' => 'screenshot.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
        ];
    }
}
