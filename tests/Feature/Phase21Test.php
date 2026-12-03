<?php

use App\Actions\CreatePurchase;
use App\Actions\ExportWorkspaceData;
use App\Actions\MarkChargePaid;
use App\Actions\UpdatePurchaseWorkStatus;
use App\Jobs\SendClientReminderJob;
use App\Mail\ClientPaymentReminderMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\ReminderPlanner;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('creates full-payment and deposit+balance one-time jobs with validation and percentage buttons', function () {
    $this->travelTo(CarbonImmutable::parse('2026-05-10 10:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create(['workspace_id' => $workspace->id]);

    // Default type is recurring
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form')
        ->call('startCreating')
        ->assertSet('type', 'recurring');

    // Full payment creates one `full` charge with null due_date
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form')
        ->call('startCreating')
        ->set('clientId', $client->id)
        ->set('type', 'one_time')
        ->set('paymentTerms', Purchase::TERMS_FULL)
        ->set('title', 'Full Site Build')
        ->set('amount', '1000.00')
        ->call('savePurchase')
        ->assertHasNoErrors();

    $fullPurchase = Purchase::withoutGlobalScope('workspace')->where('title', 'Full Site Build')->firstOrFail();
    $fullCharge = $fullPurchase->charges()->firstOrFail();
    expect($fullPurchase->payment_terms)->toBe(Purchase::TERMS_FULL)
        ->and($fullCharge->kind)->toBe(Charge::KIND_FULL)
        ->and($fullCharge->amount_minor)->toBe(100000)
        ->and($fullCharge->due_date)->toBeNull();

    // Deposit percentage quick-fill buttons (30% and 50%) and validation
    Livewire::actingAs($user)
        ->test('pages::purchases.create-form')
        ->call('startCreating')
        ->set('clientId', $client->id)
        ->set('type', 'one_time')
        ->set('paymentTerms', Purchase::TERMS_DEPOSIT)
        ->set('title', 'Deposit Job')
        ->set('amount', '1000.00')
        ->call('setDepositPercentage', 30)
        ->assertSet('depositAmount', '300.00')
        ->call('setDepositPercentage', 50)
        ->assertSet('depositAmount', '500.00')
        // 0 fails
        ->set('depositAmount', '0')
        ->call('savePurchase')
        ->assertHasErrors(['depositAmount'])
        // Equal to total fails
        ->set('depositAmount', '1000.00')
        ->call('savePurchase')
        ->assertHasErrors(['depositAmount'])
        // More than total fails
        ->set('depositAmount', '1200.00')
        ->call('savePurchase')
        ->assertHasErrors(['depositAmount'])
        // Valid 30% saves deposit (due today) + balance (null due_date)
        ->call('setDepositPercentage', 30)
        ->call('savePurchase')
        ->assertHasNoErrors();

    $depPurchase = Purchase::withoutGlobalScope('workspace')->where('title', 'Deposit Job')->firstOrFail();
    $charges = $depPurchase->charges()->orderBy('sequence')->get();
    expect($charges)->toHaveCount(2)
        ->and($charges[0]->kind)->toBe(Charge::KIND_DEPOSIT)
        ->and($charges[0]->amount_minor)->toBe(30000)
        ->and($charges[0]->due_date?->toDateString())->toBe('2026-05-10')
        ->and($charges[1]->kind)->toBe(Charge::KIND_BALANCE)
        ->and($charges[1]->amount_minor)->toBe(70000)
        ->and($charges[1]->due_date)->toBeNull();
});

it('sets balance due date on delivery, clears it when moved back, and locks terms after payment', function () {
    $this->travelTo(CarbonImmutable::parse('2026-05-12 09:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create(['workspace_id' => $workspace->id]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Web App MVP',
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'deposit_amount_minor' => 40000,
        'amount_minor' => 100000,
    ]);

    $balance = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->where('kind', Charge::KIND_BALANCE)->firstOrFail();
    expect($balance->due_date)->toBeNull();

    // Mark Delivered -> balance due_date becomes today
    app(UpdatePurchaseWorkStatus::class)->handle($purchase, Purchase::WORK_DELIVERED, $user);
    expect($balance->fresh()->due_date?->toDateString())->toBe('2026-05-12');

    // Move back to in_progress -> balance due_date clears to null while unpaid
    app(UpdatePurchaseWorkStatus::class)->handle($purchase->fresh(), Purchase::WORK_IN_PROGRESS, $user);
    expect($balance->fresh()->due_date)->toBeNull();

    // Pay deposit -> terms and deposit amount are locked on edit
    $deposit = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->where('kind', Charge::KIND_DEPOSIT)->firstOrFail();
    app(MarkChargePaid::class)->handle($deposit, $user);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase->fresh()])
        ->call('openEditModal')
        ->set('paymentTerms', Purchase::TERMS_FULL)
        ->set('amount', '2000.00')
        ->call('saveEdit')
        ->assertHasNoErrors();

    expect($purchase->fresh()->payment_terms)->toBe(Purchase::TERMS_DEPOSIT)
        ->and($purchase->fresh()->amount_minor)->toBe(100000);
});

it('plans one-time reminders without d-3, sends on late-day delivery, and renders deposit/balance/full copy', function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-05-10 08:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'currency' => 'USD',
        'timezone' => 'UTC',
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2026-05-01', 'UTC'),
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'contact_name' => 'Sari',
        'email' => 'sari@client.test',
    ]);

    $planner = app(ReminderPlanner::class);

    // 1. Recurring still gets d-3
    $recPurchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Care Retainer',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2026-05-13',
        'amount_minor' => 20000,
    ]);
    $recCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $recPurchase->id)->firstOrFail();
    $recCharge->setRelation('workspace', $workspace);
    $recCharge->setRelation('purchase', $recPurchase->setRelation('client', $client));
    expect($planner->planForCharge($recCharge, CarbonImmutable::parse('2026-05-10', 'UTC'))['stage'] ?? null)->toBe('d-3');

    // 2. Deposit + balance: null due_date -> nothing; deposit at d-3 -> nothing; d0, o3, o10 -> sent
    $job = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Brand Refresh',
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'deposit_amount_minor' => 30000,
        'deposit_due_date' => '2026-05-13',
        'amount_minor' => 100000,
    ]);
    $deposit = Charge::withoutGlobalScope('workspace')->where('purchase_id', $job->id)->where('kind', Charge::KIND_DEPOSIT)->firstOrFail();
    $deposit->setRelation('workspace', $workspace);
    $deposit->setRelation('purchase', $job->setRelation('client', $client));
    $balance = Charge::withoutGlobalScope('workspace')->where('purchase_id', $job->id)->where('kind', Charge::KIND_BALANCE)->firstOrFail();
    $balance->setRelation('workspace', $workspace);
    $balance->setRelation('purchase', $job->setRelation('client', $client));

    expect($planner->planForCharge($balance, CarbonImmutable::parse('2026-05-10', 'UTC')))->toBeNull()
        ->and($planner->planForCharge($deposit, CarbonImmutable::parse('2026-05-10', 'UTC')))->toBeNull()
        ->and($planner->planForCharge($deposit, CarbonImmutable::parse('2026-05-13', 'UTC'))['stage'] ?? null)->toBe('d0')
        ->and($planner->planForCharge($deposit, CarbonImmutable::parse('2026-05-16', 'UTC'))['stage'] ?? null)->toBe('o3')
        ->and($planner->planForCharge($deposit, CarbonImmutable::parse('2026-05-23', 'UTC'))['stage'] ?? null)->toBe('o10');

    // 3. Deliver later in the day (hour 14) -> next hourly hub:send-emails sends balance d0 once
    $this->travelTo(CarbonImmutable::parse('2026-05-15 14:00:00', 'UTC'));
    app(UpdatePurchaseWorkStatus::class)->handle($job->fresh(), Purchase::WORK_DELIVERED, $user);

    Queue::fake();
    Artisan::call('hub:send-emails');
    Queue::assertPushed(SendClientReminderJob::class, 1);

    // Running again at hour 15 deduplicates
    $this->travelTo(CarbonImmutable::parse('2026-05-15 15:00:00', 'UTC'));
    Artisan::call('hub:send-emails');
    Queue::assertPushed(SendClientReminderJob::class, 1);

    // 4. Verify Deposit, Balance, Full email wording (HTML + text)
    $depositMail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: 'Sari',
        purchaseTitle: 'Brand Refresh',
        formattedAmount: '$300.00',
        dueDate: CarbonImmutable::parse('2026-05-13', 'UTC'),
        stage: 'd0',
        chargeKind: Charge::KIND_DEPOSIT,
    );
    expect($depositMail->render())->toContain('Deposit for Brand Refresh')
        ->and(view('mail.client-payment-reminder-text', array_merge($depositMail->buildViewData(), ['message' => $depositMail]))->render())
        ->toContain('Deposit for Brand Refresh');

    $balanceMail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: 'Sari',
        purchaseTitle: 'Brand Refresh',
        formattedAmount: '$700.00',
        dueDate: CarbonImmutable::parse('2026-05-15', 'UTC'),
        stage: 'd0',
        chargeKind: Charge::KIND_BALANCE,
    );
    expect($balanceMail->render())->toContain('Balance for Brand Refresh, now that the work is delivered')
        ->and(view('mail.client-payment-reminder-text', array_merge($balanceMail->buildViewData(), ['message' => $balanceMail]))->render())
        ->toContain('Balance for Brand Refresh, now that the work is delivered');

    $fullMail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: 'Sari',
        purchaseTitle: 'Logo Pack',
        formattedAmount: '$500.00',
        dueDate: CarbonImmutable::parse('2026-05-15', 'UTC'),
        stage: 'd0',
        chargeKind: Charge::KIND_FULL,
    );
    expect($fullMail->render())->toContain('Payment for Logo Pack')
        ->and(view('mail.client-payment-reminder-text', array_merge($fullMail->buildViewData(), ['message' => $fullMail]))->render())
        ->toContain('Payment for Logo Pack');
});

it('shows monthly recurring income per currency, excludes null due dates from due lists, and exports kind', function () {
    Storage::fake('local');
    config()->set('hub.export_disk', 'local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD', 'timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create(['workspace_id' => $workspace->id]);

    // Active monthly $100 + active yearly $1200 ($100/mo) + paused $500 + cancelled $500
    Purchase::factory()->recurring('monthly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    Purchase::factory()->recurring('yearly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 120000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    Purchase::factory()->recurring('monthly')->paused()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 50000,
        'currency' => 'USD',
    ]);
    Purchase::factory()->recurring('monthly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 50000,
        'currency' => 'USD',
        'status' => 'cancelled',
    ]);
    // Second currency active subscription
    Purchase::factory()->recurring('monthly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 500000,
        'currency' => 'IDR',
        'status' => 'active',
    ]);

    // Awaiting delivery one-time job
    app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Awaiting Delivery Job',
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
        'amount_minor' => 75000,
    ]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Monthly recurring income')
        ->assertSee('$200.00')
        ->assertSee(Currency::format(500000, 'IDR'))
        ->assertSee('3 active subscriptions')
        ->assertSee('awaiting delivery')
        ->assertSee('1 job')
        ->assertSee('All caught up');

    $zipPath = app(ExportWorkspaceData::class)->handle($workspace);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();
    $chargesCsv = (string) $zip->getFromName('charges.csv');
    $zip->close();

    expect($chargesCsv)->toContain('id,purchase_id,sequence,kind,amount_minor,currency,due_date')
        ->and($chargesCsv)->toContain(',full,75000,USD,,');
});
