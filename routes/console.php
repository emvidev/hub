<?php

use App\Enums\UserType;
use App\Mail\AdminUsageReportMail;
use App\Models\MailSendCount;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ChargeGenerator;
use App\Services\CurrentWorkspace;
use App\Services\EmailDispatcher;
use App\Services\UsageStatsCollector;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('hub:generate-charges', function (ChargeGenerator $generator, CurrentWorkspace $currentWorkspace): void {
    $total = 0;

    Workspace::query()->each(function (Workspace $workspace) use ($generator, $currentWorkspace, &$total): void {
        $currentWorkspace->set($workspace);

        try {
            $total += $generator->generateForWorkspace($workspace);
        } finally {
            $currentWorkspace->clear();
        }
    });

    $this->info("Generated {$total} charge(s).");
})->purpose('Generate due recurring charges up to the 35-day horizon');

Schedule::command('hub:generate-charges')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('hub:plans:check')->daily()->withoutOverlapping()->onOneServer();
Schedule::command('hub:plans:reconcile')->everyTenMinutes()->withoutOverlapping()->onOneServer();

Artisan::command('hub:plans:prune-payments', function (): void {
    $deleted = PlanPayment::query()
        ->where('created_at', '<', CarbonImmutable::now()->subYears(10))
        ->delete();

    $this->info("Pruned {$deleted} plan payment(s).");
})->purpose('Delete Pro payment records older than 10 years');

Schedule::command('hub:plans:prune-payments')->monthly()->withoutOverlapping()->onOneServer();

Artisan::command('hub:mail-counts:prune', function (): void {
    $deleted = MailSendCount::query()
        ->where('date', '<', CarbonImmutable::now('UTC')->subDays(400)->toDateString())
        ->delete();

    $this->info("Pruned {$deleted} mail send count row(s).");
})->purpose('Delete mail send count rows older than 400 days');

Schedule::command('hub:mail-counts:prune')->daily()->withoutOverlapping()->onOneServer();

Artisan::command('hub:send-emails', function (EmailDispatcher $dispatcher, CurrentWorkspace $currentWorkspace): void {
    $queued = 0;

    Workspace::query()->each(function (Workspace $workspace) use ($dispatcher, $currentWorkspace, &$queued): void {
        $localNow = CarbonImmutable::now($workspace->timezone);

        if ($localNow->hour < 8) {
            return;
        }

        $currentWorkspace->set($workspace);

        try {
            if ($localNow->hour === 8) {
                $result = $dispatcher->dispatchForWorkspace($workspace, $localNow);
                $queued += $result['digest_queued'] + $result['reminders_queued'];
            } else {
                $queued += $dispatcher->dispatchDeliveryDueTodayForWorkspace($workspace, $localNow);
            }
        } finally {
            $currentWorkspace->clear();
        }
    });

    $this->info("Queued {$queued} email(s).");
})->purpose('Queue daily owner digests and client payment reminders at 08:00 workspace local time');

Schedule::command('hub:send-emails')->hourly()->withoutOverlapping()->onOneServer();

Artisan::command('hub:prune-exports', function (): void {
    $disk = Storage::disk((string) config('hub.export_disk', 'local'));
    $cutoff = now()->subHours(24)->getTimestamp();
    $deleted = 0;

    foreach ($disk->allFiles('exports') as $path) {
        if ($disk->lastModified($path) < $cutoff) {
            $disk->delete($path);
            $deleted++;
        }
    }

    $localDisk = Storage::disk('local');
    foreach ($localDisk->allFiles('outgoing-invoices') as $path) {
        if ($localDisk->lastModified($path) < $cutoff) {
            $localDisk->delete($path);
            $deleted++;
        }
    }

    $this->info("Pruned {$deleted} expired export(s).");
})->purpose('Delete workspace export archives older than 24 hours');

Schedule::command('hub:prune-exports')->daily()->withoutOverlapping()->onOneServer();

Artisan::command('hub:stats {--email : Send the weekly usage report email to HUB_ADMIN_EMAIL if configured}', function (UsageStatsCollector $collector): void {
    $stats = $collector->collect();

    $rows = [
        ['Users (total / verified)', "{$stats['users_total']} / {$stats['users_verified']}"],
        ['New users (7d / 30d)', "{$stats['users_new_7d']} / {$stats['users_new_30d']}"],
        ['Workspaces (total / with purchase / active 7d)', "{$stats['workspaces_total']} / {$stats['workspaces_with_purchase']} / {$stats['workspaces_active_7d']}"],
        ['Clients', (string) $stats['clients_total']],
        ['Purchases (total / one-time / recurring)', "{$stats['purchases_total']} / {$stats['purchases_one_time']} / {$stats['purchases_recurring']}"],
        ['Payments received (7d)', (string) $stats['payments_received_7d']],
        ['Client reminders sent (7d / 30d)', "{$stats['client_reminders_7d']} / {$stats['client_reminders_30d']}"],
        ['Bounces / complaints (30d)', "{$stats['bounces_30d']} / {$stats['complaints_30d']}"],
        ['Owner digests sent (7d)', (string) $stats['digests_7d']],
        ['Feedback: new bugs / new feature requests (7d)', "{$stats['feedback_bugs_7d']} / {$stats['feedback_features_7d']}"],
    ];

    $this->table(['Metric', 'Count'], $rows);

    $adminEmail = config('hub.admin_email');
    if ($this->option('email') && is_string($adminEmail) && $adminEmail !== '') {
        $dateLabel = CarbonImmutable::now((string) config('app.timezone', 'UTC'))->isoFormat('MMM D, YYYY');
        Mail::to($adminEmail)->send(new AdminUsageReportMail($stats, $dateLabel));
        $this->info("Usage report sent to {$adminEmail}.");
    }
})->purpose('Display aggregate Hub usage counts (no PII) and optionally email HUB_ADMIN_EMAIL');

Artisan::command('hub:app-owner {email : User email address} {--revoke : Revert user back to customer}', function (): int {
    $rawEmail = $this->argument('email');
    $email = is_string($rawEmail) ? strtolower(trim($rawEmail)) : '';
    $user = $email !== '' ? User::query()->whereRaw('LOWER(email) = ?', [$email])->first() : null;

    if ($user === null) {
        $this->error("No user found with email {$email}.");

        return 1;
    }

    $targetType = $this->option('revoke') ? UserType::Customer : UserType::AppOwner;
    $user->forceFill(['type' => $targetType])->save();

    if ($targetType === UserType::AppOwner) {
        $this->info("{$user->email} is now an app owner.");
    } else {
        $this->info("{$user->email} is now a customer.");
    }

    return 0;
})->purpose('Grant or revoke app owner access for a Hub user');

Schedule::command('hub:stats --email')
    ->weeklyOn(1, '08:00')
    ->timezone((string) config('app.timezone', 'UTC'))
    ->when(fn (): bool => filled(config('hub.admin_email')))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backup:clean')
    ->dailyAt('02:00')
    ->timezone('UTC')
    ->environments(['production'])
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('backup:run --only-db')
    ->dailyAt('02:30')
    ->timezone('UTC')
    ->environments(['production'])
    ->withoutOverlapping()
    ->onOneServer();
