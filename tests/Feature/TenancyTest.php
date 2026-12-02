<?php

use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Gate;

/**
 * @return array{userA: User, workspaceA: Workspace, userB: User, workspaceB: Workspace}
 */
function twoWorkspaces(): array
{
    $userA = User::factory()->create();
    $workspaceA = Workspace::factory()->create(['name' => 'Workspace A', 'timezone' => 'UTC']);
    $workspaceA->users()->attach($userA->id, ['role' => 'owner']);

    $userB = User::factory()->create();
    $workspaceB = Workspace::factory()->create(['name' => 'Workspace B', 'timezone' => 'UTC']);
    $workspaceB->users()->attach($userB->id, ['role' => 'owner']);

    return compact('userA', 'workspaceA', 'userB', 'workspaceB');
}

test('BelongsToWorkspace scopes queries and auto-fills workspace_id for the current workspace', function () {
    ['userA' => $userA, 'workspaceA' => $workspaceA, 'workspaceB' => $workspaceB] = twoWorkspaces();

    app(CurrentWorkspace::class)->set($workspaceB);
    $foreignClient = Client::factory()->create(['name' => 'Foreign Client']);

    $this->actingAs($userA);
    app(CurrentWorkspace::class)->clear();

    $ownClient = Client::create(['name' => 'Own Client']);

    expect($ownClient->workspace_id)->toBe($workspaceA->id)
        ->and(Client::query()->pluck('id')->all())->toBe([$ownClient->id])
        ->and(Client::query()->find($foreignClient->id))->toBeNull();
});

test('policies deny cross-workspace access for Client, CatalogItem, Purchase, and Charge', function () {
    ['userA' => $userA, 'workspaceB' => $workspaceB] = twoWorkspaces();

    app(CurrentWorkspace::class)->set($workspaceB);
    $clientB = Client::factory()->create();
    $itemB = CatalogItem::factory()->create();
    $purchaseB = Purchase::factory()->create(['client_id' => $clientB->id]);
    $chargeB = Charge::factory()->create(['purchase_id' => $purchaseB->id]);

    $this->actingAs($userA);
    app(CurrentWorkspace::class)->clear();

    expect(Gate::forUser($userA)->allows('view', $clientB))->toBeFalse()
        ->and(Gate::forUser($userA)->allows('view', $itemB))->toBeFalse()
        ->and(Gate::forUser($userA)->allows('view', $purchaseB))->toBeFalse()
        ->and(Gate::forUser($userA)->allows('view', $chargeB))->toBeFalse();
});

test('workspace today helper uses workspace timezone', function () {
    $utcPlus13 = Workspace::factory()->create(['timezone' => 'Pacific/Tongatapu']);
    $utcMinus10 = Workspace::factory()->create(['timezone' => 'Pacific/Honolulu']);

    $this->travelTo('2026-06-15 12:00:00 UTC');

    expect($utcPlus13->today()->toDateString())->toBe('2026-06-16')
        ->and($utcMinus10->today()->toDateString())->toBe('2026-06-15');
});

test('BelongsToWorkspace fails closed when there is no current workspace', function () {
    $workspace = Workspace::factory()->create();
    app(CurrentWorkspace::class)->set($workspace);
    Client::factory()->create(['name' => 'Scoped Client']);

    app(CurrentWorkspace::class)->clear();

    expect(Client::query()->count())->toBe(0)
        ->and(Client::withoutGlobalScope('workspace')->count())->toBe(1);
});
