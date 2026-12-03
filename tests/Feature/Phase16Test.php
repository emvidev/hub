<?php

use App\Notifications\BackupNotifiable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;

it('schedules backup:clean, backup:run, and backup:monitor at the stated UTC times in production only', function () {
    $events = collect(app(Schedule::class)->events());

    $clean = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:clean'));
    $run = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:run'));
    $monitor = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:monitor'));

    expect($clean)->not->toBeNull()
        ->and($clean->expression)->toBe('0 2 * * *')
        ->and($clean->timezone)->toBe('UTC')
        ->and($clean->environments)->toBe(['production'])
        ->and($clean->withoutOverlapping)->toBeTrue()
        ->and($clean->onOneServer)->toBeTrue();

    expect($run)->not->toBeNull()
        ->and($run->expression)->toBe('30 2 * * *')
        ->and($run->timezone)->toBe('UTC')
        ->and($run->environments)->toBe(['production'])
        ->and($run->withoutOverlapping)->toBeTrue()
        ->and($run->onOneServer)->toBeTrue();

    expect($monitor)->not->toBeNull()
        ->and($monitor->expression)->toBe('0 3 * * *')
        ->and($monitor->timezone)->toBe('UTC')
        ->and($monitor->environments)->toBe(['production'])
        ->and($monitor->withoutOverlapping)->toBeTrue()
        ->and($monitor->onOneServer)->toBeTrue();
});

it('configures backups disk, included folders, mysql single-transaction dump, and retention', function () {
    expect(config('filesystems.disks.backups.driver'))->toBe('s3')
        ->and(config('filesystems.disks.backups.root'))->toBe('hub')
        ->and(config('filesystems.disks.backups.visibility'))->toBe('private')
        ->and(config('filesystems.disks.backups.throw'))->toBeTrue();

    expect(config('backup.backup.name'))->toBe('hub')
        ->and(config('backup.backup.destination.disks'))->toBe(['backups'])
        ->and(config('backup.backup.source.databases'))->toBe(['mysql'])
        ->and(config('database.connections.mysql.dump.useSingleTransaction'))->toBeTrue();

    $includes = config('backup.backup.source.files.include');
    expect($includes)->toBe([
        storage_path('app/public/logos'),
        storage_path('app/private/feedback'),
    ])->and($includes)->not->toContain(base_path());

    expect(config('backup.monitor_backups.0.disks'))->toBe(['backups'])
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(7)
        ->and(config('backup.cleanup.default_strategy.keep_daily_backups_for_days'))->toBe(30)
        ->and(config('backup.cleanup.default_strategy.keep_weekly_backups_for_weeks'))->toBe(8)
        ->and(config('backup.cleanup.default_strategy.keep_monthly_backups_for_months'))->toBe(6);
});

it('routes backup alerts to HUB_ADMIN_EMAIL on problems only and skips when empty', function () {
    $notifiable = app(BackupNotifiable::class);
    $dummyNotification = new BackupHasFailedNotification(new BackupHasFailed(new Exception('disk full')));

    config()->set('hub.admin_email', 'owner@hub.test');
    expect($notifiable->routeNotificationForMail($dummyNotification))->toBe('owner@hub.test');

    config()->set('hub.admin_email', '');
    expect($notifiable->routeNotificationForMail($dummyNotification))->toBe([]);

    $channels = config('backup.notifications.notifications');
    expect($channels[BackupHasFailedNotification::class])->toBe(['mail'])
        ->and($channels[UnhealthyBackupWasFoundNotification::class])->toBe(['mail'])
        ->and($channels[CleanupHasFailedNotification::class])->toBe(['mail'])
        ->and($channels[BackupWasSuccessfulNotification::class])->toBe([])
        ->and($channels[HealthyBackupWasFoundNotification::class])->toBe([])
        ->and($channels[CleanupWasSuccessfulNotification::class])->toBe([]);
});
