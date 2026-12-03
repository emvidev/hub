<?php

use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

it('supports catalog CRUD and archive/restore scoped to the workspace', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $otherWorkspace = Workspace::factory()->create();
    $foreignItem = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWorkspace->id,
        'name' => 'Foreign Service',
        'default_price_minor' => 5000,
    ]);

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->call('startCreating')
        ->set('name', 'Monthly Retainer')
        ->set('defaultPrice', '350.00')
        ->set('defaultType', 'recurring')
        ->set('defaultFrequency', 'monthly')
        ->call('saveItem')
        ->assertHasNoErrors();

    $item = CatalogItem::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->firstOrFail();
    expect($item->default_price_minor)->toBe(35000)
        ->and($item->default_type)->toBe('recurring')
        ->and($item->default_frequency)->toBe('monthly');

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->call('toggleArchive', $item->id);

    expect($item->fresh()->archived_at)->not->toBeNull();

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->assertDontSee('Foreign Service');

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->call('editItem', $foreignItem->id)
        ->assertStatus(404);
});

it('editing a catalog item does not change existing purchases or charges', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Client A']);
    $item = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Original Service',
        'default_price_minor' => 10000,
        'default_type' => 'one_time',
    ]);

    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'catalog_item_id' => $item->id,
        'title' => $item->name,
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'created_by' => $user->id,
    ]);

    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => now()->addDays(7)->toDateString(),
    ]);

    Livewire::actingAs($user)
        ->test('pages::catalog.index')
        ->call('editItem', $item->id)
        ->set('name', 'Renamed Service')
        ->set('defaultPrice', '250.00')
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($purchase->fresh()->title)->toBe('Original Service')
        ->and($purchase->fresh()->amount_minor)->toBe(10000)
        ->and($charge->fresh()->amount_minor)->toBe(10000);
});
