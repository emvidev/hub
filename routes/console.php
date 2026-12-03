<?php

use App\Models\Workspace;
use App\Services\ChargeGenerator;
use App\Services\CurrentWorkspace;
use App\Services\EmailDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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

Artisan::command('hub:send-emails', function (EmailDispatcher $dispatcher, CurrentWorkspace $currentWorkspace): void {
    $queued = 0;

    Workspace::query()->each(function (Workspace $workspace) use ($dispatcher, $currentWorkspace, &$queued): void {
        $localNow = CarbonImmutable::now($workspace->timezone);

        if ($localNow->hour !== 8) {
            return;
        }

        $currentWorkspace->set($workspace);

        try {
            $result = $dispatcher->dispatchForWorkspace($workspace, $localNow);
            $queued += $result['digest_queued'] + $result['reminders_queued'];
        } finally {
            $currentWorkspace->clear();
        }
    });

    $this->info("Queued {$queued} email(s).");
})->purpose('Queue daily owner digests and client payment reminders at 08:00 workspace local time');

Schedule::command('hub:send-emails')->hourly()->withoutOverlapping()->onOneServer();
