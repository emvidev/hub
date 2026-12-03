<?php

use App\Actions\CreatePurchase;
use App\Actions\EndPurchase;
use App\Actions\MarkChargePaid;
use App\Actions\PausePurchase;
use App\Actions\ResumePurchase;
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
use Illuminate\Validation\ValidationException;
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
        ->test('pages::purchases.create-form')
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
        ->test('pages::purchases.create-form')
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
        ->test('pages::purchases.create-form')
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
        $dueDate = match ($i) {
            1 => now()->subDays(3)->toDateString(),
            4 => now()->addDays(5)->toDateString(),
            default => now()->addDays(10)->toDateString(),
        };

        $purchase = $action->handle($workspace, $user, [
            'client_id' => $client->id,
            'title' => "Purchase {$i}",
            'amount_minor' => 10000,
            'type' => 'one_time',
            'due_date' => $dueDate,
            'work_status' => $i === 2 ? 'completed' : 'not_started',
        ]);

        if ($i === 2) {
            $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();
            app(MarkChargePaid::class)->handle($charge, $user);
        }
    }

    // 6th active purchase blocked on free plan
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form')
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
        ->set('filter', 'due_soon')
        ->assertSee('Purchase 4')
        ->assertDontSee('Purchase 1')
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

    $regeneratedCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();
    expect($regeneratedCharge->paid_at)->toBeNull();
    expect($regeneratedCharge->voided_at)->not->toBeNull();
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
        ->assertSee('Mark unpaid')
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

it('handles two pause and resume cycles without recreating skipped periods', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Pause Client']);

    $this->travelTo(CarbonImmutable::parse('2025-01-01 09:00:00', 'UTC'));

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Monthly Sub',
        'amount_minor' => 10000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-01-01',
    ]);

    // Pause Feb 15, resume Apr 15 (Mar 1 and Apr 1 skipped)
    $this->travelTo(CarbonImmutable::parse('2025-02-15 09:00:00', 'UTC'));
    app(PausePurchase::class)->handle($purchase, $user);

    $this->travelTo(CarbonImmutable::parse('2025-04-15 09:00:00', 'UTC'));
    app(ResumePurchase::class)->handle($purchase, $user);

    // Second pause Jun 15, resume Jul 15 (Jul 1 skipped; Mar 1 and Apr 1 must never come back)
    $this->travelTo(CarbonImmutable::parse('2025-06-15 09:00:00', 'UTC'));
    app(PausePurchase::class)->handle($purchase, $user);

    $this->travelTo(CarbonImmutable::parse('2025-07-15 09:00:00', 'UTC'));
    app(ResumePurchase::class)->handle($purchase, $user);

    $dueDates = Charge::withoutGlobalScope('workspace')
        ->where('purchase_id', $purchase->id)
        ->orderBy('sequence')
        ->pluck('due_date')
        ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
        ->all();

    expect($dueDates)->not->toContain('2025-03-01', '2025-04-01', '2025-07-01');
    expect($dueDates)->toContain('2025-01-01', '2025-02-01', '2025-05-01', '2025-06-01', '2025-08-01');
});

it('deletes forecast charges on pause and regenerates once when resumed in the same period', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Cycle Client']);

    $this->travelTo(CarbonImmutable::parse('2025-01-10 09:00:00', 'UTC'));

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Same Period Retainer',
        'amount_minor' => 20000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-01-01',
    ]);

    // Horizon (35 days from Jan 10 = Feb 14) already generated Feb 1 forecast charge
    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->count())->toBe(2);

    // Pause on Jan 15: Feb 1 forecast is deleted & logged as charge.removed
    $this->travelTo(CarbonImmutable::parse('2025-01-15 09:00:00', 'UTC'));
    app(PausePurchase::class)->handle($purchase, $user);

    expect(Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->count())->toBe(1);
    expect(Activity::withoutGlobalScope('workspace')
        ->where('subject_id', $purchase->id)
        ->where('event', 'charge.removed')
        ->exists())->toBeTrue();

    // Resume on Jan 20 (same period): Feb 1 charge comes back exactly once, no voided row
    $this->travelTo(CarbonImmutable::parse('2025-01-20 09:00:00', 'UTC'));
    app(ResumePurchase::class)->handle($purchase, $user);

    $charges = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->orderBy('sequence')->get();
    expect($charges)->toHaveCount(2);
    expect($charges->whereNotNull('voided_at'))->toHaveCount(0);
    expect(CarbonImmutable::parse($charges[1]->due_date)->toDateString())->toBe('2025-02-01');
});

it('voids forecast charges on recurring end and earlier end_date edit, and ends only after end_date', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'End Client']);

    $this->travelTo(CarbonImmutable::parse('2025-01-05 09:00:00', 'UTC'));

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Ending Sub',
        'amount_minor' => 10000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-01-01',
        'end_date' => '2025-02-01',
    ]);

    // Just before end_date (Jan 25): still active even though 35-day horizon >= Feb 1
    $this->travelTo(CarbonImmutable::parse('2025-01-25 09:00:00', 'UTC'));
    Artisan::call('hub:generate-charges');
    expect($purchase->fresh()->status)->toBe('active');

    // Editing end_date earlier to 2025-01-15 voids Feb 1 charge
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openEditModal')
        ->set('endDate', '2025-01-15')
        ->call('saveEdit')
        ->assertHasNoErrors();

    $febCharge = Charge::withoutGlobalScope('workspace')
        ->where('purchase_id', $purchase->id)
        ->where('sequence', 1)
        ->firstOrFail();
    expect($febCharge->voided_at)->not->toBeNull();

    // Just after end_date (Jan 16): hourly command marks purchase ended
    $this->travelTo(CarbonImmutable::parse('2025-01-16 09:00:00', 'UTC'));
    Artisan::call('hub:generate-charges');
    expect($purchase->fresh()->status)->toBe('ended');

    // Direct EndPurchase on another active recurring purchase voids future unpaid forecasts
    $activeRecurring = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Direct End Sub',
        'amount_minor' => 15000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-02-01',
    ]);

    app(EndPurchase::class)->handle($activeRecurring, $user);
    expect($activeRecurring->fresh()->status)->toBe('ended');
    expect(Charge::withoutGlobalScope('workspace')
        ->where('purchase_id', $activeRecurring->id)
        ->whereNull('voided_at')
        ->count())->toBe(0);
});

it('updates unpaid and forecast charges on edit, locks paid one-time, refuses voided markPaid, and deletes activities', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Edit Client']);

    $this->travelTo(CarbonImmutable::parse('2025-01-10 09:00:00', 'UTC'));

    // One-time edit updates amount and due_date until paid
    $oneTime = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Logo Design',
        'amount_minor' => 50000,
        'type' => 'one_time',
        'due_date' => '2025-01-20',
    ]);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $oneTime])
        ->call('openEditModal')
        ->set('amount', '650.00')
        ->set('dueDate', '2025-01-25')
        ->call('saveEdit')
        ->assertHasNoErrors();

    $oneTimeCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $oneTime->id)->firstOrFail();
    expect($oneTimeCharge->amount_minor)->toBe(65000);
    expect(CarbonImmutable::parse($oneTimeCharge->due_date)->toDateString())->toBe('2025-01-25');

    // Mark paid: subsequent edit locks amount & dueDate, and delete surfaces real message
    app(MarkChargePaid::class)->handle($oneTimeCharge, $user);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $oneTime])
        ->call('openEditModal')
        ->set('title', 'Logo Design Final')
        ->set('amount', '999.00')
        ->set('dueDate', '2025-02-10')
        ->call('saveEdit')
        ->assertHasNoErrors()
        ->call('deletePurchase')
        ->assertHasErrors(['delete']);

    expect($oneTimeCharge->fresh()->amount_minor)->toBe(65000);
    expect(CarbonImmutable::parse($oneTimeCharge->fresh()->due_date)->toDateString())->toBe('2025-01-25');

    // Recurring edit updates forecast (>= today) while past-due (< today) keeps old amount
    $recurring = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Retainer',
        'amount_minor' => 10000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-01-01',
    ]);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $recurring])
        ->call('openEditModal')
        ->set('amount', '120.00')
        ->call('saveEdit')
        ->assertHasNoErrors();

    $pastDue = Charge::withoutGlobalScope('workspace')->where('purchase_id', $recurring->id)->where('sequence', 0)->firstOrFail();
    $forecast = Charge::withoutGlobalScope('workspace')->where('purchase_id', $recurring->id)->where('sequence', 1)->firstOrFail();
    expect($pastDue->amount_minor)->toBe(10000);
    expect($forecast->amount_minor)->toBe(12000);

    $updatedActivity = Activity::withoutGlobalScope('workspace')
        ->where('subject_id', $recurring->id)
        ->where('event', 'purchase.updated')
        ->latest('id')
        ->firstOrFail();
    expect($updatedActivity->properties)->toMatchArray([
        'old_amount_minor' => 10000,
        'new_amount_minor' => 12000,
    ]);

    // Voided charge refuses markPaid; deleting unpaid purchase deletes its activities
    app(EndPurchase::class)->handle($recurring, $user);
    expect(fn () => app(MarkChargePaid::class)->handle($forecast->fresh(), $user))->toThrow(ValidationException::class);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $recurring])
        ->call('deletePurchase')
        ->assertRedirect(route('purchases.index'));

    expect(Activity::withoutGlobalScope('workspace')->where('subject_id', $recurring->id)->count())->toBe(0);
});

it('preserves overdue history when end_date is edited into the past', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Past End Client']);

    $this->travelTo(CarbonImmutable::parse('2025-02-15 09:00:00', 'UTC'));

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Past End Sub',
        'amount_minor' => 10000,
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2025-01-01',
    ]);

    // Set end_date in the past (2025-01-15): Jan 1 & Feb 1 are overdue (< Feb 15) and must stay unvoided; Mar 1 (>= Feb 15) is voided
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openEditModal')
        ->set('endDate', '2025-01-15')
        ->call('saveEdit')
        ->assertHasNoErrors();

    $jan = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->where('sequence', 0)->firstOrFail();
    $feb = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->where('sequence', 1)->firstOrFail();
    $mar = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->where('sequence', 2)->firstOrFail();

    expect($jan->voided_at)->toBeNull();
    expect($feb->voided_at)->toBeNull();
    expect($mar->voided_at)->not->toBeNull();
});
