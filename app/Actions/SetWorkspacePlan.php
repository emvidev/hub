<?php

namespace App\Actions;

use App\Models\AdminAction;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;

class SetWorkspacePlan
{
    public function __construct(private readonly ActivityLogger $activities) {}

    public function previewProUntil(Workspace $workspace, int $months): CarbonImmutable
    {
        $base = ($workspace->plan === 'pro' && $workspace->plan_expires_at !== null && CarbonImmutable::parse($workspace->plan_expires_at)->isFuture())
            ? CarbonImmutable::parse($workspace->plan_expires_at)
            : CarbonImmutable::now();

        return $base->addMonthsNoOverflow($months);
    }

    public function handle(
        Workspace $workspace,
        string $plan,
        int $months = 1,
        ?User $adminActor = null,
        ?string $note = null,
        bool $bySupport = false,
    ): ?CarbonImmutable {
        $event = $bySupport ? 'plan.changed_by_support' : 'plan.changed';

        if ($plan === 'pro') {
            $newExpiry = $this->previewProUntil($workspace, $months);

            $workspace->forceFill([
                'plan' => 'pro',
                'plan_expires_at' => $newExpiry,
            ])->save();

            $this->activities->log($workspace, $workspace, $event, actor: $adminActor, properties: [
                'plan' => 'pro',
                'plan_expires_at' => $newExpiry->toIso8601String(),
                'months' => $months,
            ]);

            if ($adminActor instanceof User) {
                AdminAction::create([
                    'admin_user_id' => $adminActor->id,
                    'action' => 'plan.extended',
                    'subject_type' => Workspace::class,
                    'subject_id' => $workspace->id,
                    'note' => $note,
                    'meta' => [
                        'months' => $months,
                        'pro_until' => $newExpiry->toIso8601String(),
                    ],
                    'created_at' => now(),
                ]);
            }

            return $newExpiry;
        }

        $workspace->forceFill([
            'plan' => 'free',
            'plan_expires_at' => null,
        ])->save();

        $this->activities->log($workspace, $workspace, $event, actor: $adminActor, properties: [
            'plan' => 'free',
        ]);

        if ($adminActor instanceof User) {
            AdminAction::create([
                'admin_user_id' => $adminActor->id,
                'action' => 'plan.set_free',
                'subject_type' => Workspace::class,
                'subject_id' => $workspace->id,
                'note' => $note,
                'created_at' => now(),
            ]);
        }

        return null;
    }
}
