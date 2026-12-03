<?php

use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\User;
use App\Models\Workspace;
use App\Services\PlanEntitlements;
use Livewire\Livewire;

it('blocks creating clients and catalog items past the free plan limit while excluding archived records', function () {
    config(['plans.free.clients' => 2, 'plans.free.catalog_items' => 2]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['plan' => 'free']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Client 1']);
    $archivedClient = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Archived Client',
        'archived_at' => now(),
    ]);
    Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Client 2']);

    $entitlements = app(PlanEntitlements::class);
    expect($entitlements->canCreate($workspace, 'clients'))->toBeFalse();

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->set('name', 'Client 3')
        ->call('saveClient')
        ->assertHasErrors(['name']);

    $archivedClient->update(['archived_at' => null]);
    config(['plans.free.clients' => 1]);

    // Lowering the limit never deletes or hides existing records
    expect(Client::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(3);

    $this->actingAs($user)
        ->get(route('clients.index'))
        ->assertOk()
        ->assertSee('Client 1')
        ->assertSee('Client 2');

    CatalogItem::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Item 1', 'default_price_minor' => 1000]);
    CatalogItem::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Item 2', 'default_price_minor' => 2000]);

    expect($entitlements->canCreate($workspace, 'catalog_items'))->toBeFalse();

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->set('name', 'Item 3')
        ->set('defaultPrice', '30.00')
        ->call('saveItem')
        ->assertHasErrors(['name']);
});

it('refuses restoring an archived client or catalog item when the workspace is at its plan limit', function () {
    config(['plans.free.clients' => 1, 'plans.free.catalog_items' => 1]);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['plan' => 'free']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Active Client']);
    $archivedClient = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Archived Client',
        'archived_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('toggleArchive', $archivedClient->id)
        ->assertHasErrors(['limit']);

    expect($archivedClient->fresh()->archived_at)->not->toBeNull();

    Livewire::actingAs($user)
        ->test('pages::clients.show', ['client' => $archivedClient])
        ->call('toggleArchive')
        ->assertHasErrors(['limit']);

    expect($archivedClient->fresh()->archived_at)->not->toBeNull();

    CatalogItem::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Active Item', 'default_price_minor' => 1000]);
    $archivedItem = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Archived Item',
        'default_price_minor' => 1000,
        'archived_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->call('toggleArchive', $archivedItem->id)
        ->assertHasErrors(['limit']);

    expect($archivedItem->fresh()->archived_at)->not->toBeNull();
});
