<?php

use App\Actions\MarkChargePaid;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

it('shows the three-step onboarding checklist on an empty workspace', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['name' => 'Fresh Studio']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Livewire::actingAs($user)
        ->test('pages::dashboard.index')
        ->assertSee('Get started with Hub')
        ->assertSee('Add a client')
        ->assertSee('Record a purchase')
        ->assertSee('Turn on client reminders (optional)');
});

it('computes dashboard card metrics accurately and excludes paid, voided, and foreign charges', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);

    $this->travelTo(CarbonImmutable::parse('2025-05-10 10:00:00', 'UTC'));

    // 1) Active monthly recurring ($100.00): 1 overdue ($100), 1 due in 5 days ($100), 1 paid ($100), 1 voided ($100)
    $monthly = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Monthly Retainer',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);

    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $monthly->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-05', // overdue
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $monthly->id,
        'sequence' => 1,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-15', // due in 5 days (within 7 days & 14 days)
    ]);
    $paid = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $monthly->id,
        'sequence' => 2,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-04-05',
    ]);
    app(MarkChargePaid::class)->handle($paid, $user);

    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $monthly->id,
        'sequence' => 3,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-12',
        'voided_at' => now(),
    ]);

    // 2) Active yearly recurring ($1200.00/yr = $100.00/mo): charge due in 12 days ($1200) -> in outstanding, not in 7 days
    $yearly = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Yearly Hosting',
        'type' => 'recurring',
        'frequency' => 'yearly',
        'amount_minor' => 120000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $yearly->id,
        'sequence' => 0,
        'amount_minor' => 120000,
        'currency' => 'USD',
        'due_date' => '2025-05-22',
    ]);

    // 3) Paused recurring ($500.00): must NOT count in active recurring
    Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Paused Sub',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 50000,
        'currency' => 'USD',
        'status' => 'paused',
        'work_status' => 'not_started',
    ]);

    // 4) Foreign workspace charge ($999.00): must be completely excluded
    $otherWs = Workspace::factory()->create(['currency' => 'USD']);
    $otherClient = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $otherWs->id, 'name' => 'Other']);
    $otherPurchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'client_id' => $otherClient->id,
        'title' => 'Foreign',
        'type' => 'one_time',
        'amount_minor' => 99900,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'purchase_id' => $otherPurchase->id,
        'sequence' => 0,
        'amount_minor' => 99900,
        'currency' => 'USD',
        'due_date' => '2025-05-01',
    ]);

    $component = Livewire::actingAs($user)->test('pages::dashboard.index');

    expect($component->instance()->metrics)->toMatchArray([
        'overdue_minor' => 10000,
        'overdue_count' => 1,
        'due_soon_minor' => 10000,
        'due_soon_count' => 1,
        'outstanding_minor' => 10000, // overdue + due today only (excludes future forecasts)
        'active_recurring_count' => 2,
        'monthly_equivalent_minor' => 20000, // 10000 + (120000 / 12)
        'currency' => 'USD',
    ]);
});

it('supports one-click mark paid and undo from dashboard and rejects foreign charges', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Click Client']);

    $this->travelTo(CarbonImmutable::parse('2025-05-10 10:00:00', 'UTC'));

    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Quick Pay',
        'type' => 'one_time',
        'amount_minor' => 45000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 45000,
        'currency' => 'USD',
        'due_date' => '2025-05-08',
    ]);

    Livewire::actingAs($user)
        ->test('pages::dashboard.index')
        ->assertSee('Quick Pay')
        ->call('markPaid', $charge->id)
        ->assertDispatched('notify');

    expect($charge->fresh()->paid_at)->not->toBeNull();

    Livewire::actingAs($user)
        ->test('pages::dashboard.index')
        ->call('markUnpaid', $charge->id)
        ->assertDispatched('notify');

    expect($charge->fresh()->paid_at)->toBeNull();

    // Foreign workspace charge returns 404 (ModelNotFoundException)
    $otherWs = Workspace::factory()->create();
    $otherClient = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $otherWs->id, 'name' => 'Other']);
    $otherPurchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'client_id' => $otherClient->id,
        'title' => 'Other',
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    $otherCharge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'purchase_id' => $otherPurchase->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-08',
    ]);

    Livewire::actingAs($user)
        ->test('pages::dashboard.index')
        ->call('markPaid', $otherCharge->id)
        ->assertNotFound();

    expect($otherCharge->fresh()->paid_at)->toBeNull();
});

it('uses workspace timezone around midnight for UTC+13 and UTC-10', function () {
    // At 2025-05-10 12:00 UTC:
    // - Pacific/Apia (UTC+13) is 2025-05-11 01:00 -> 2025-05-10 is OVERDUE
    // - Pacific/Honolulu (UTC-10) is 2025-05-10 02:00 -> 2025-05-10 is DUE TODAY (not overdue)
    $this->travelTo(CarbonImmutable::parse('2025-05-10 12:00:00', 'UTC'));

    $userApia = User::factory()->create();
    $wsApia = Workspace::factory()->create(['timezone' => 'Pacific/Apia', 'currency' => 'USD']);
    $wsApia->users()->attach($userApia->id, ['role' => 'owner']);
    $clientApia = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsApia->id, 'name' => 'Apia']);
    $purchaseApia = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsApia->id,
        'client_id' => $clientApia->id,
        'title' => 'Apia Deal',
        'type' => 'one_time',
        'amount_minor' => 30000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsApia->id,
        'purchase_id' => $purchaseApia->id,
        'sequence' => 0,
        'amount_minor' => 30000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    $apiaDashboard = Livewire::actingAs($userApia)->test('pages::dashboard.index');
    expect($apiaDashboard->instance()->metrics['overdue_minor'])->toBe(30000);
    expect($apiaDashboard->instance()->metrics['due_soon_minor'])->toBe(0);

    app(CurrentWorkspace::class)->clear();

    $userHonolulu = User::factory()->create();
    $wsHonolulu = Workspace::factory()->create(['timezone' => 'Pacific/Honolulu', 'currency' => 'USD']);
    $wsHonolulu->users()->attach($userHonolulu->id, ['role' => 'owner']);
    $clientHonolulu = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $wsHonolulu->id, 'name' => 'Honolulu']);
    $purchaseHonolulu = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsHonolulu->id,
        'client_id' => $clientHonolulu->id,
        'title' => 'Honolulu Deal',
        'type' => 'one_time',
        'amount_minor' => 30000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $wsHonolulu->id,
        'purchase_id' => $purchaseHonolulu->id,
        'sequence' => 0,
        'amount_minor' => 30000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    $honoluluDashboard = Livewire::actingAs($userHonolulu)->test('pages::dashboard.index');
    expect($honoluluDashboard->instance()->metrics['overdue_minor'])->toBe(0);
    expect($honoluluDashboard->instance()->metrics['due_soon_minor'])->toBe(30000);
});

it('renders mobile bottom navigation and groups overdue and due-today charges into needs action', function () {
    $this->travelTo(CarbonImmutable::parse('2025-05-10 10:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Alpha Co']);

    $overduePurchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Overdue Retainer',
        'type' => 'one_time',
        'amount_minor' => 25000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $overduePurchase->id,
        'sequence' => 0,
        'amount_minor' => 25000,
        'currency' => 'USD',
        'due_date' => '2025-05-08',
    ]);

    $todayPurchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Today Milestone',
        'type' => 'one_time',
        'amount_minor' => 15000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'not_started',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $todayPurchase->id,
        'sequence' => 0,
        'amount_minor' => 15000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('aria-label="Mobile navigation"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('open-shell-create-purchase', false)
        ->assertSee('Needs action')
        ->assertSee('Due today')
        ->assertSee('Overdue Retainer')
        ->assertSee('Today Milestone');

    $component = Livewire::actingAs($user)->test('pages::dashboard.index');
    expect($component->instance()->metrics['due_today_minor'])->toBe(15000);
    expect($component->instance()->metrics['due_today_count'])->toBe(1);
    expect($component->instance()->needsActionCharges->pluck('purchase.title')->all())
        ->toBe(['Overdue Retainer', 'Today Milestone']);
});
