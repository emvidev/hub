<?php

use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\Workspace;
use App\Services\ReminderPlanner;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

function makePlannerCharge(array $overrides = []): Charge
{
    $workspace = new Workspace(array_merge([
        'timezone' => 'UTC',
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2025-05-01 08:00:00', 'UTC'),
    ], $overrides['workspace'] ?? []));

    $client = new Client(array_merge([
        'name' => 'Avery',
        'email' => 'avery@example.test',
        'reminders_enabled' => true,
        'archived_at' => null,
        'email_bounced_at' => null,
    ], $overrides['client'] ?? []));

    $purchase = new Purchase(array_merge([
        'title' => 'Retainer',
        'status' => 'active',
        'client_reminders_enabled' => true,
    ], $overrides['purchase'] ?? []));
    $purchase->setRelation('client', $client);
    $purchase->setRelation('workspace', $workspace);

    $charge = new Charge(array_merge([
        'due_date' => '2025-05-10',
        'paid_at' => null,
        'voided_at' => null,
    ], $overrides['charge'] ?? []));
    $charge->id = '01JTESTCHARGE0000000000001';
    $charge->created_at = $overrides['charge']['created_at'] ?? CarbonImmutable::parse('2025-05-01 09:00:00', 'UTC');
    $charge->setRelation('purchase', $purchase);
    $charge->setRelation('workspace', $workspace);

    return $charge;
}

it('plans due_soon, due_today, and overdue stages with deterministic dedupe keys', function () {
    $planner = new ReminderPlanner;
    $charge = makePlannerCharge();

    expect($planner->planForCharge($charge, CarbonImmutable::parse('2025-05-07', 'UTC')))
        ->toMatchArray(['type' => 'client_due_soon', 'stage' => 'd-3', 'dedupe_key' => 'client_due_soon:01JTESTCHARGE0000000000001:d-3']);

    expect($planner->planForCharge($charge, CarbonImmutable::parse('2025-05-10', 'UTC')))
        ->toMatchArray(['type' => 'client_due_today', 'stage' => 'd0', 'dedupe_key' => 'client_due_today:01JTESTCHARGE0000000000001:d0']);

    expect($planner->planForCharge($charge, CarbonImmutable::parse('2025-05-13', 'UTC')))
        ->toMatchArray(['type' => 'client_overdue', 'stage' => 'o3', 'dedupe_key' => 'client_overdue:01JTESTCHARGE0000000000001:o3']);

    expect($planner->planForCharge($charge, CarbonImmutable::parse('2025-05-20', 'UTC')))
        ->toMatchArray(['type' => 'client_overdue', 'stage' => 'o10', 'dedupe_key' => 'client_overdue:01JTESTCHARGE0000000000001:o10']);

    expect($planner->planForCharge($charge, CarbonImmutable::parse('2025-05-08', 'UTC')))->toBeNull();
});

it('enforces the eligibility matrix and max 2 overdue cap', function () {
    $planner = new ReminderPlanner;
    $today = CarbonImmutable::parse('2025-05-10', 'UTC');

    expect($planner->planForCharge(makePlannerCharge(['workspace' => ['client_reminders_enabled' => false]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['purchase' => ['client_reminders_enabled' => false]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['client' => ['reminders_enabled' => false]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['client' => ['archived_at' => now()]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['client' => ['email_bounced_at' => now()]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['client' => ['email' => 'not-an-email']]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['charge' => ['paid_at' => now()]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['charge' => ['voided_at' => now()]]), $today))->toBeNull();
    expect($planner->planForCharge(makePlannerCharge(['purchase' => ['status' => 'paused']]), $today))->toBeNull();

    // Max 2 overdue cap
    expect($planner->planForCharge(makePlannerCharge(), CarbonImmutable::parse('2025-05-20', 'UTC'), sentOverdueCount: 2))->toBeNull();
});

it('blocks backdated charges and charges due before client reminders were enabled (R4)', function () {
    $planner = new ReminderPlanner;

    // Created on May 12 for a May 10 due date -> backdated, never triggers
    $backdated = makePlannerCharge([
        'charge' => [
            'due_date' => '2025-05-10',
            'created_at' => CarbonImmutable::parse('2025-05-12 09:00:00', 'UTC'),
        ],
    ]);
    expect($planner->planForCharge($backdated, CarbonImmutable::parse('2025-05-13', 'UTC')))->toBeNull();

    // Reminders enabled on May 11 for a May 10 due date -> never triggers
    $preEnable = makePlannerCharge([
        'workspace' => [
            'client_reminders_enabled' => true,
            'client_reminders_enabled_at' => CarbonImmutable::parse('2025-05-11 08:00:00', 'UTC'),
        ],
        'charge' => ['due_date' => '2025-05-10'],
    ]);
    expect($planner->planForCharge($preEnable, CarbonImmutable::parse('2025-05-13', 'UTC')))->toBeNull();
});
