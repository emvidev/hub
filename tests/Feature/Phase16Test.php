<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('schedules backup:clean and backup:run --only-db at the stated UTC times in production only', function () {
    $events = collect(app(Schedule::class)->events());

    $clean = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:clean'));
    $run = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'backup:run --only-db'));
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

    expect($monitor)->toBeNull();
});

it('configures local database-only backups with 3-day retention and no encryption', function () {
    expect(config('filesystems.disks.backups.driver'))->toBe('local')
        ->and(config('filesystems.disks.backups.root'))->toBe(storage_path('app/private/backups'))
        ->and(config('filesystems.disks.backups.throw'))->toBeTrue();

    expect(config('backup.backup.name'))->toBe('hub')
        ->and(config('backup.backup.destination.disks'))->toBe(['backups'])
        ->and(config('backup.backup.source.databases'))->toBe(['mysql'])
        ->and(config('backup.backup.source.files.include'))->toBe([])
        ->and(config('backup.backup.password'))->toBeNull()
        ->and(config('backup.backup.encryption'))->toBe('none')
        ->and(config('database.connections.mysql.dump.useSingleTransaction'))->toBeTrue();

    expect(config('backup.monitor_backups'))->toBe([])
        ->and(config('backup.cleanup.default_strategy.keep_all_backups_for_days'))->toBe(3)
        ->and(config('backup.cleanup.default_strategy.keep_daily_backups_for_days'))->toBe(0)
        ->and(config('backup.cleanup.default_strategy.keep_weekly_backups_for_weeks'))->toBe(0)
        ->and(config('backup.cleanup.default_strategy.keep_monthly_backups_for_months'))->toBe(0)
        ->and(config('backup.cleanup.default_strategy.keep_yearly_backups_for_years'))->toBe(0);
});
