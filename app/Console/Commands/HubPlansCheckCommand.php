<?php

namespace App\Console\Commands;

use App\Mail\PlanExpiryNoticeMail;
use App\Models\EmailLog;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class HubPlansCheckCommand extends Command
{
    protected $signature = 'hub:plans:check';

    protected $description = 'Send 7-day Pro expiry reminders and expiry-day notices to workspace owners.';

    public function handle(): int
    {
        Workspace::query()
            ->where('plan', 'pro')
            ->whereNotNull('plan_expires_at')
            ->with(['users' => fn ($query) => $query->wherePivot('role', 'owner')])
            ->each(function (Workspace $workspace): void {
                if ($workspace->plan_expires_at === null) {
                    return;
                }

                $today = $workspace->today();
                $expiryLocal = CarbonImmutable::parse($workspace->plan_expires_at)
                    ->timezone($workspace->timezone)
                    ->startOfDay();
                $expiryDateString = $expiryLocal->toDateString();
                $expiryFormatted = $expiryLocal->format('M j, Y');

                $kind = null;
                if ($expiryDateString === $today->addDays(7)->toDateString()) {
                    $kind = 'expiring_7d';
                } elseif ($expiryDateString <= $today->toDateString()) {
                    $kind = 'expired';
                }

                if ($kind === null) {
                    return;
                }

                foreach ($workspace->users as $owner) {
                    if ($owner->email === '') {
                        continue;
                    }

                    $dedupeKey = "plan-{$kind}:{$workspace->id}:{$expiryDateString}:{$owner->id}";
                    if (EmailLog::withoutGlobalScope('workspace')->where('dedupe_key', $dedupeKey)->exists()) {
                        continue;
                    }

                    Mail::to($owner->email)->send(new PlanExpiryNoticeMail(
                        workspace: $workspace,
                        kind: $kind,
                        expiryDateFormatted: $expiryFormatted,
                    ));

                    EmailLog::withoutGlobalScope('workspace')->create([
                        'workspace_id' => $workspace->id,
                        'type' => "plan_{$kind}",
                        'user_id' => $owner->id,
                        'recipient_email' => $owner->email,
                        'dedupe_key' => $dedupeKey,
                        'status' => 'sent',
                        'sent_at' => now(),
                    ]);
                }
            });

        return self::SUCCESS;
    }
}
