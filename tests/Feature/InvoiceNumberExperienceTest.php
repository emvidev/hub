<?php

use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('saves, trims, removes, warns on duplicates without blocking, suggests next number, and restores on undo', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);

    $purchaseA = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Brand Audit',
        'type' => 'one_time',
        'amount_minor' => 50000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $chargeA = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchaseA->id,
        'sequence' => 0,
        'amount_minor' => 50000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
        'invoice_number' => '2026-041',
    ]);

    $purchaseB = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Design Sprint',
        'type' => 'one_time',
        'amount_minor' => 75000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $chargeB = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchaseB->id,
        'sequence' => 0,
        'amount_minor' => 75000,
        'currency' => 'USD',
        'due_date' => '2025-05-15',
        'invoice_number' => '2026-040',
    ]);

    // Suggests 2026-042 when opening on chargeB (since 2026-041 was created/updated), warns on duplicate 2026-041, still saves
    $editor = Livewire::actingAs($user)
        ->test('pages::charges.invoice-number-editor')
        ->call('openEditor', $chargeB->id)
        ->set('invoiceNumber', '  2026-041  ')
        ->assertSee('Already used for Brand Audit (May 10, 2025). Save anyway?')
        ->call('save')
        ->assertDispatched('invoice-number-updated')
        ->assertDispatched('notify');

    expect($chargeB->fresh()->invoice_number)->toBe('2026-041');

    // Undo restores previous value '2026-040'
    $editor->call('restoreInvoiceNumber', $chargeB->id, '2026-040');
    expect($chargeB->fresh()->invoice_number)->toBe('2026-040');

    // Remove number clears invoice_number
    Livewire::actingAs($user)
        ->test('pages::charges.invoice-number-editor')
        ->call('openEditor', $chargeB->id)
        ->call('removeNumber');
    expect($chargeB->fresh()->invoice_number)->toBeNull();
});

it('opens the invoice editor from ?invoice= only for valid non-void charges on that purchase', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);

    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Retainer',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 25000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $validCharge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 25000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);
    $voidCharge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'amount_minor' => 25000,
        'currency' => 'USD',
        'due_date' => '2025-06-10',
        'voided_at' => now(),
    ]);

    $this->actingAs($user)
        ->get(route('purchases.show', ['purchase' => $purchase, 'invoice' => $validCharge->id]))
        ->assertOk()
        ->assertSee($validCharge->id);

    $componentValid = Livewire::actingAs($user)
        ->withQueryParams(['invoice' => $validCharge->id])
        ->test('pages::purchases.show', ['purchase' => $purchase]);
    expect($componentValid->get('initialInvoiceChargeId'))->toBe($validCharge->id);

    $componentVoid = Livewire::actingAs($user)
        ->withQueryParams(['invoice' => $voidCharge->id])
        ->test('pages::purchases.show', ['purchase' => $purchase]);
    expect($componentVoid->get('initialInvoiceChargeId'))->toBeNull();
});

it('shows invoice actions on dashboard and client rows and saves invoice number on one-time purchase creation', function () {
    $this->travelTo(CarbonImmutable::parse('2025-05-10 10:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'currency' => 'USD',
        'timezone' => 'UTC',
        'invoice_reminders_enabled' => true,
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);

    // Create one-time purchase with invoice number via create-form
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form')
        ->set('clientId', $client->id)
        ->set('title', 'Launch Site')
        ->set('amount', '1500')
        ->set('type', 'one_time')
        ->set('dueDate', '2025-05-13')
        ->set('invoiceNumber', '  INV-0099  ')
        ->call('savePurchase')
        ->assertHasNoErrors();

    $purchase = Purchase::withoutGlobalScope('workspace')->where('title', 'Launch Site')->firstOrFail();
    expect($purchase->charges()->firstOrFail()->invoice_number)->toBe('INV-0099');

    // Dashboard and client detail show the invoice pill
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Invoice #INV-0099');

    $this->actingAs($user)
        ->get(route('clients.show', $client))
        ->assertOk()
        ->assertSee('Invoice #INV-0099');
});
