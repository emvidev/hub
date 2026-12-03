<?php

use App\Actions\CreatePurchase;
use App\Actions\MarkChargePaid;
use App\Models\Activity;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ChargeGenerator;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;

it('creates one-time and recurring purchases with snapshots, inline client, and backdated catch-up charges', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $catalogItem = CatalogItem::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Brand Refresh',
        'default_type' => 'one_time',
        'default_price_minor' => 150000,
    ]);

    Livewire::actingAs($user)
        ->test('pages::purchases.index')
        ->call('startCreating')
        ->set('creatingInlineClient', true)
        ->set('inlineClientName', 'inline Co')
        ->set('inlineClientEmail', 'billing@inline.test')
        ->set('catalogItemId', (string) $catalogItem->id)
        ->set('title', 'Brand Refresh Q2')
        ->set('amount', '1500.00')
        ->set('type', 'one_time')
        ->set('dueDate', now()->addDays(10)->toDateString())
        ->call('savePurchase')
        ->assertHasNoErrors();

    $purchase = Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->firstOrFail();
    expect($purchase->title)->toBe('Brand Refresh Q2');
    expect($purchase->amount_minor)->toBe(150000);
    expect($purchase->client->name)->toBe('inline Co');
    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->count())->toBe(1);

    // Updating catalog item price does not mutate existing purchase snapshot
    $catalogItem->update(['default_price_minor' => 250000]);
    expect($purchase->fresh()->amount_minor)->toBe(150000);

    // Backdated recurring purchase generates catch-up charges up to 35-day horizon
    $backdatedAnchor = CarbonImmutable::now('UTC')->subMonths(2)->startOfDay()->toDateString();

    Livewire::actingAs($user)
        ->test('pages::purchases.index')
        ->call('startCreating')
        ->set('clientId', (string) $purchase->client_id)
        ->set('title', 'Monthly Retainer')
        ->set('amount', '500.00')
        ->set('type', 'recurring')
        ->set('frequency', 'monthly')
        ->set('anchorDate', $backdatedAnchor)
        ->call('savePurchase')
        ->assertHasNoErrors();

    $recurring = Purchase::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('type', 'recurring')
        ->firstOrFail();

    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $recurring->id)->count())->toBeGreaterThanOrEqual(3);
    expect(Activity::withoutGlobalScope('workspace')
        ->where('subject_type', Purchase::class)
        ->where('subject_id', $recurring->id)
        ->where('event', 'purchase.created')
        ->exists())->toBeTrue();
});

it('rejects foreign workspace clients when creating a purchase', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $otherWorkspace = Workspace::factory()->create();
    $foreignClient = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWorkspace->id,
        'name' => 'Foreign Client',
    ]);

    Livewire::actingAs($user)
        ->test('pages::purchases.index')
        ->call('startCreating')
        ->set('clientId', (string) $foreignClient->id)
        ->set('title', 'Attempted Cross-Tenant')
        ->set('amount', '100.00')
        ->set('type', 'one_time')
        ->set('dueDate', now()->addDays(7)->toDateString())
        ->call('savePurchase')
        ->assertHasErrors(['clientId']);

    expect(Purchase::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count())->toBe(0);
});

it('filters purchases on index and enforces active_purchases limit on free plan', function () {
    config()->set('plans.free.active_purchases', 5);

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['plan' => 'free', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Limit Client',
    ]);

    $action = app(CreatePurchase::class);

    foreach (range(1, 5) as $i) {
        $purchase = $action->handle($workspace, $user, [
            'client_id' => $client->id,
            'title' => "Purchase {$i}",
            'amount_minor' => 10000,
            'type' => 'one_time',
            'due_date' => $i === 1 ? now()->subDays(3)->toDateString() : now()->addDays(10)->toDateString(),
            'work_status' => $i === 2 ? 'completed' : 'not_started',
        ]);

        if ($i === 2) {
            $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();
            app(MarkChargePaid::class)->handle($charge, $user);
        }
    }

    // 6th active purchase blocked on free plan
    Livewire::actingAs($user)
        ->test('pages::purchases.index')
        ->call('startCreating')
        ->set('clientId', (string) $client->id)
        ->set('title', 'Over Limit Purchase')
        ->set('amount', '100.00')
        ->set('type', 'one_time')
        ->set('dueDate', now()->addDays(7)->toDateString())
        ->call('savePurchase')
        ->assertHasErrors(['title']);

    Livewire::actingAs($user)
        ->test('pages::purchases.index')
        ->set('filter', 'overdue')
        ->assertSee('Purchase 1')
        ->assertDontSee('Purchase 3')
        ->set('filter', 'done')
        ->assertSee('Purchase 2')
        ->assertDontSee('Purchase 1');
});

it('supports mark paid, undo, pause, resume, cancel, end, and delete rules with activity logging', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Acme Studio',
    ]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Retainer',
        'amount_minor' => 25000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => now()->addDays(5)->toDateString(),
    ]);

    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();

    // Mark paid & undo from purchase detail
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('markPaid', $charge->id)
        ->assertHasNoErrors();

    expect($charge->fresh()->paid_at)->not->toBeNull();
    expect($charge->fresh()->paid_by)->toBe($user->id);

    // Deleting a purchase with paid charges is refused
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('deletePurchase')
        ->assertHasErrors(['delete']);

    expect($purchase->fresh())->not->toBeNull();

    // Undo payment, pause, resume, cancel
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('markUnpaid', $charge->id)
        ->call('pause')
        ->call('resume')
        ->call('cancel')
        ->assertHasNoErrors();

    expect($charge->fresh()->paid_at)->toBeNull();
    expect($charge->fresh()->voided_at)->not->toBeNull();
    expect($purchase->fresh()->status)->toBe('cancelled');

    $events = Activity::withoutGlobalScope('workspace')
        ->where('subject_type', Purchase::class)
        ->where('subject_id', $purchase->id)
        ->pluck('event')
        ->all();

    expect($events)->toContain('charge.marked_paid', 'charge.marked_unpaid', 'purchase.paused', 'purchase.resumed', 'charge.voided', 'purchase.cancelled');

    // Now that no charges are paid, delete succeeds
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('deletePurchase')
        ->assertRedirect(route('purchases.index'));

    expect(Purchase::withoutGlobalScope('workspace')->find($purchase->id))->toBeNull();
});

it('shows purchases and payments history on client show and allows mark paid and undo', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Northwind',
    ]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Website Audit',
        'amount_minor' => 75000,
        'type' => 'one_time',
        'due_date' => now()->addDays(7)->toDateString(),
    ]);

    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();

    Livewire::actingAs($user)
        ->test('pages::clients.show', ['client' => $client])
        ->assertSee('Website Audit')
        ->call('markPaid', $charge->id)
        ->assertSee('Undo')
        ->call('markUnpaid', $charge->id)
        ->assertSee('Mark received');
});

it('runs ChargeGenerator idempotently and isolates workspaces in hub:generate-charges', function () {
    $wsA = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $wsB = Workspace::factory()->create(['timezone' => 'America/New_York', 'currency' => 'EUR']);

    $clientA = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsA->id, 'name' => 'Client A']);
    $clientB = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsB->id, 'name' => 'Client B']);

    $anchor = CarbonImmutable::now('UTC')->subDays(10)->toDateString();

    $purchaseA = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsA->id,
        'client_id' => $clientA->id,
        'title' => 'Sub A',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'anchor_date' => $anchor,
        'status' => 'active',
        'work_status' => 'not_started',
    ]);

    $purchaseB = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsB->id,
        'client_id' => $clientB->id,
        'title' => 'Sub B',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 20000,
        'currency' => 'EUR',
        'anchor_date' => $anchor,
        'status' => 'active',
        'work_status' => 'not_started',
    ]);

    $generator = app(ChargeGenerator::class);
    $createdFirst = $generator->generateForPurchase($purchaseA);
    $createdSecond = $generator->generateForPurchase($purchaseA);

    expect($createdFirst)->toBeGreaterThan(0);
    expect($createdSecond)->toBe(0);

    // Running scheduled command generates for both workspaces and clears CurrentWorkspace afterwards
    Artisan::call('hub:generate-charges');

    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchaseA->id)->count())->toBe($createdFirst);
    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchaseB->id)->count())->toBeGreaterThan(0);
    expect(app(CurrentWorkspace::class)->get())->toBeNull();
});
