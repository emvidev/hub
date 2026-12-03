<?php

use App\Models\Purchase;
use App\Models\Workspace;
use App\Services\ChargeScheduler;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

function makeSchedulerPurchase(array $attributes = []): Purchase
{
    $workspace = new Workspace(['timezone' => $attributes['timezone'] ?? 'UTC']);
    $purchase = new Purchase(array_merge([
        'type' => 'recurring',
        'frequency' => 'monthly',
        'status' => 'active',
        'anchor_date' => '2025-01-31',
    ], $attributes));
    $purchase->setRelation('workspace', $workspace);

    return $purchase;
}

it('handles monthly anchor on 31st across non-leap February and shorter months', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase(['anchor_date' => '2025-01-31']);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2025-05-15', 'UTC')),
    );

    expect($dates)->toBe([
        '2025-01-31',
        '2025-02-28',
        '2025-03-31',
        '2025-04-30',
    ]);
});

it('handles monthly anchor on 31st across leap-year February', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase(['anchor_date' => '2024-01-31']);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2024-04-05', 'UTC')),
    );

    expect($dates)->toBe([
        '2024-01-31',
        '2024-02-29',
        '2024-03-31',
    ]);
});

it('handles yearly anchor on Feb 29 across non-leap and leap years', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase([
        'frequency' => 'yearly',
        'anchor_date' => '2024-02-29',
    ]);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2028-03-01', 'UTC')),
    );

    expect($dates)->toBe([
        '2024-02-29',
        '2025-02-28',
        '2026-02-28',
        '2027-02-28',
        '2028-02-29',
    ]);
});

it('respects end_date inclusively and stops generating afterwards', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase([
        'anchor_date' => '2025-01-15',
        'end_date' => '2025-03-15',
    ]);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2025-06-30', 'UTC')),
    );

    expect($dates)->toBe([
        '2025-01-15',
        '2025-02-15',
        '2025-03-15',
    ]);
});

it('skips paused periods without backfilling when resumed', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase([
        'anchor_date' => '2025-01-10',
        'status' => 'active',
        'paused_at' => CarbonImmutable::parse('2025-02-01 09:00:00', 'UTC'),
        'resumed_at' => CarbonImmutable::parse('2025-04-05 09:00:00', 'UTC'),
    ]);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2025-05-15', 'UTC')),
    );

    expect($dates)->toBe([
        '2025-01-10',
        '2025-04-10',
        '2025-05-10',
    ]);
});

it('stops generating charges while currently paused', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase([
        'anchor_date' => '2025-01-10',
        'status' => 'paused',
        'paused_at' => CarbonImmutable::parse('2025-02-05 09:00:00', 'UTC'),
    ]);

    $dates = array_map(
        fn (array $item): string => $item['due_date']->toDateString(),
        $scheduler->scheduleFor($purchase, CarbonImmutable::parse('2025-05-15', 'UTC')),
    );

    expect($dates)->toBe([
        '2025-01-10',
    ]);
});

it('schedules a single charge for one_time purchases', function () {
    $scheduler = new ChargeScheduler;
    $purchase = makeSchedulerPurchase([
        'type' => 'one_time',
        'frequency' => null,
        'anchor_date' => null,
    ]);

    $schedule = $scheduler->scheduleFor(
        $purchase,
        CarbonImmutable::parse('2025-05-15', 'UTC'),
        CarbonImmutable::parse('2025-02-20', 'UTC'),
    );

    expect($schedule)->toHaveCount(1);
    expect($schedule[0]['sequence'])->toBe(0);
    expect($schedule[0]['due_date']->toDateString())->toBe('2025-02-20');
    expect($schedule[0]['period_start'])->toBeNull();
    expect($schedule[0]['period_end'])->toBeNull();
});
