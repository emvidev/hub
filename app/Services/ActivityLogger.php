<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public function log(Workspace $workspace, Model $subject, string $event, ?User $actor = null, array $properties = []): Activity
    {
        return Activity::withoutGlobalScope('workspace')->create([
            'workspace_id' => $workspace->id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'actor_id' => $actor?->id,
            'event' => $event,
            'properties' => $properties,
            'created_at' => now(),
        ]);
    }
}
