<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class HubPlanCommand extends Command
{
    protected $signature = 'hub:plan
        {email : Email of a workspace member}
        {plan : Target plan (free or pro)}
        {--months=1 : Number of months to extend Pro}
        {--workspace= : Workspace ID when the user owns multiple workspaces}';

    protected $description = 'Set or extend a workspace plan (free or pro) for a user\'s owned workspace.';

    public function handle(ActivityLogger $activities): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $plan = mb_strtolower(trim((string) $this->argument('plan')));
        $months = (int) $this->option('months');

        if (! in_array($plan, ['free', 'pro'], true)) {
            $this->error('Plan must be "free" or "pro".');

            return self::FAILURE;
        }

        if ($plan === 'pro' && $months < 1) {
            $this->error('The --months option must be at least 1.');

            return self::FAILURE;
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user === null) {
            $this->error("No user found with email [{$email}].");

            return self::FAILURE;
        }

        $ownedWorkspaces = $user->workspaces()
            ->wherePivot('role', 'owner')
            ->get();

        if ($ownedWorkspaces->isEmpty()) {
            $this->error("User [{$email}] does not own any workspaces.");

            return self::FAILURE;
        }

        $workspaceOption = $this->option('workspace');
        $workspace = null;

        if (is_string($workspaceOption) && trim($workspaceOption) !== '') {
            $workspace = $ownedWorkspaces->firstWhere('id', trim($workspaceOption));
            if ($workspace === null) {
                $this->error("Workspace [{$workspaceOption}] is not owned by [{$email}].");

                return self::FAILURE;
            }
        } elseif ($ownedWorkspaces->count() === 1) {
            $workspace = $ownedWorkspaces->first();
        } else {
            if (! $this->input->isInteractive()) {
                $this->error('User owns multiple workspaces. Pass --workspace=<id> to select one.');

                return self::FAILURE;
            }

            $choices = $ownedWorkspaces->mapWithKeys(
                fn (Workspace $ws): array => [$ws->id => "{$ws->name} ({$ws->id})"]
            )->all();

            $selectedId = $this->choice('Which workspace should be updated?', $choices);
            if (! is_string($selectedId)) {
                return self::FAILURE;
            }

            $workspace = $ownedWorkspaces->firstWhere('id', $selectedId);
        }

        if (! $workspace instanceof Workspace) {
            return self::FAILURE;
        }

        if ($plan === 'pro') {
            $base = ($workspace->plan === 'pro' && $workspace->plan_expires_at !== null && CarbonImmutable::parse($workspace->plan_expires_at)->isFuture())
                ? CarbonImmutable::parse($workspace->plan_expires_at)
                : CarbonImmutable::now();

            $newExpiry = $base->addMonthsNoOverflow($months);

            $workspace->forceFill([
                'plan' => 'pro',
                'plan_expires_at' => $newExpiry,
            ])->save();

            $activities->log($workspace, $workspace, 'plan.changed', properties: [
                'plan' => 'pro',
                'plan_expires_at' => $newExpiry->toIso8601String(),
                'months' => $months,
            ]);

            $this->info("Workspace [{$workspace->name}] ({$workspace->id}) set to Pro until {$newExpiry->toDateString()}.");

            return self::SUCCESS;
        }

        $workspace->forceFill([
            'plan' => 'free',
            'plan_expires_at' => null,
        ])->save();

        $activities->log($workspace, $workspace, 'plan.changed', properties: [
            'plan' => 'free',
        ]);

        $this->info("Workspace [{$workspace->name}] ({$workspace->id}) downgraded to Free.");

        return self::SUCCESS;
    }
}
