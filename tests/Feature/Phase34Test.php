<?php

use App\Jobs\SendHubInvoiceJob;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/**
 * @return array{0: User, 1: Workspace, 2: Client}
 */
function createPhase34Setup(bool $invoicesEnabled = false): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    if ($invoicesEnabled) {
        InvoiceSettings::factory()->enabled()->create([
            'workspace_id' => $workspace->id,
            'consent_accepted_by' => $user->id,
        ]);
    }

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
    ]);

    return [$user, $workspace, $client];
}

it('opens Hub invoice preview after Delivered when Hub invoices are on and issues on confirm', function (): void {
    Queue::fake();
    [$user, $workspace, $client] = createPhase34Setup(invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'work_status' => Purchase::WORK_IN_PROGRESS,
    ]);
    $balance = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => null,
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showCreateInvoiceModal', true)
        ->assertSet('showSendInvoiceModal', false)
        ->assertSet('createInvoiceChargeId', $balance->id)
        ->assertSet('createInvoiceAfterDelivery', true)
        ->assertSee('Send the invoice for the balance?')
        ->assertSee('Not now')
        ->assertSee('Attach your own PDF instead')
        ->call('issueAndSendInvoice')
        ->assertSet('showCreateInvoiceModal', false);

    Queue::assertPushed(SendHubInvoiceJob::class);
    expect(Invoice::withoutGlobalScope('workspace')->where('charge_id', $balance->id)->exists())->toBeTrue();
});

it('opens upload modal after Delivered when Hub invoices are off and keeps PDF required', function (): void {
    [$user, $workspace, $client] = createPhase34Setup(invoicesEnabled: false);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
        'work_status' => Purchase::WORK_IN_PROGRESS,
    ]);
    $fullCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => null,
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showSendInvoiceModal', true)
        ->assertSet('showCreateInvoiceModal', false)
        ->assertSet('sendInvoiceChargeId', $fullCharge->id)
        ->assertSee('Send the invoice for the payment?')
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);
});

it('opens upload modal with monthly limit callout when Free plan is at 10-invoice limit', function (): void {
    [$user, $workspace, $client] = createPhase34Setup(invoicesEnabled: true);

    $dummyPurchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);
    $dummyCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $dummyPurchase->id,
        'kind' => Charge::KIND_FULL,
    ]);
    for ($i = 1; $i <= 10; $i++) {
        Invoice::factory()->create([
            'workspace_id' => $workspace->id,
            'charge_id' => $dummyCharge->id,
            'number' => "LIM-2026-00{$i}",
            'issued_on' => $workspace->today()->toDateString(),
        ]);
    }

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'work_status' => Purchase::WORK_IN_PROGRESS,
    ]);
    Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => null,
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showSendInvoiceModal', true)
        ->assertSet('showCreateInvoiceModal', false)
        ->assertSet('sendInvoiceLimitNotice', true)
        ->assertSee("You've used your 10 Hub invoices this month.");
});

it('switches between upload modal and Hub invoice preview for the same charge', function (): void {
    [$user, $workspace, $client] = createPhase34Setup(invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'work_status' => Purchase::WORK_IN_PROGRESS,
    ]);
    $balance = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => null,
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showCreateInvoiceModal', true)
        ->assertSet('createInvoiceChargeId', $balance->id)
        ->call('switchToUploadInvoice')
        ->assertSet('showCreateInvoiceModal', false)
        ->assertSet('showSendInvoiceModal', true)
        ->assertSet('sendInvoiceChargeId', $balance->id)
        ->assertSee('No PDF? Let Hub create the invoice')
        ->call('switchToCreateInvoice')
        ->assertSet('showSendInvoiceModal', false)
        ->assertSet('showCreateInvoiceModal', true)
        ->assertSet('createInvoiceChargeId', $balance->id);
});

it('does not open Hub invoice preview after Delivered if the charge already has a Hub invoice', function (): void {
    [$user, $workspace, $client] = createPhase34Setup(invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
        'work_status' => Purchase::WORK_IN_PROGRESS,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => null,
    ]);
    Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'charge_id' => $charge->id,
        'number' => 'EX-2026-0001',
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showCreateInvoiceModal', false)
        ->assertSet('showSendInvoiceModal', false);
});
