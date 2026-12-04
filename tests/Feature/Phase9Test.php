<?php

use App\Actions\ExportWorkspaceData;
use App\Actions\MarkChargePaid;
use App\Jobs\SendOwnerDigestJob;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('falls back reply-to to owner email and requires contact_email when client reminders are on', function () {
    $owner = User::factory()->create(['email' => 'owner@studio.test']);
    $workspace = Workspace::factory()->create([
        'contact_email' => null,
        'client_reminders_enabled' => false,
    ]);
    $workspace->users()->attach($owner->id, ['role' => 'owner']);

    $mail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: 'Avery',
        purchaseTitle: 'Audit',
        formattedAmount: '$100.00',
        dueDate: CarbonImmutable::parse('2025-05-10', 'UTC'),
        stage: 'd0',
    );

    expect($mail->hasReplyTo('owner@studio.test'))->toBeTrue();

    // Turning on client reminders with no contact email is refused
    Livewire::actingAs($owner)
        ->test('pages::settings.reminders')
        ->set('clientRemindersEnabled', true)
        ->call('saveSettings')
        ->assertHasErrors(['clientRemindersEnabled']);

    // While reminders are on, clearing contact_email in Workspace settings is refused
    $workspace->update(['contact_email' => 'billing@studio.test', 'client_reminders_enabled' => true]);
    app(CurrentWorkspace::class)->clear();

    Livewire::actingAs($owner)
        ->test('pages::settings.workspace')
        ->set('contactEmail', '')
        ->call('updateWorkspaceSettings')
        ->assertHasErrors(['contactEmail']);
});

it('ignores late bounce for an old email address and uses app locale on email html tag', function () {
    $rawSecret = 'test-resend-secret-key-bytes-1234';
    config()->set('services.resend.webhook_secret', 'whsec_'.base64_encode($rawSecret));

    $workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Fixed Client',
        'email' => 'new@client.test',
    ]);
    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'client_id' => $client->id,
        'recipient_email' => 'old@client.test',
        'dedupe_key' => 'late-bounce-test',
        'provider_message_id' => 're_late_bounce_1',
        'status' => 'sent',
    ]);

    $body = json_encode([
        'type' => 'email.bounced',
        'data' => [
            'email_id' => 're_late_bounce_1',
            'to' => ['old@client.test'],
            'bounce' => [
                'type' => 'Permanent',
                'message' => 'Old address bounced',
            ],
        ],
    ], JSON_THROW_ON_ERROR);
    $svixId = 'msg_late_bounce_1';
    $timestamp = (string) time();
    $sig = base64_encode(hash_hmac('sha256', "{$svixId}.{$timestamp}.{$body}", $rawSecret, true));

    $this->call(
        'POST',
        route('webhooks.resend'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SVIX_ID' => $svixId,
            'HTTP_SVIX_TIMESTAMP' => $timestamp,
            'HTTP_SVIX_SIGNATURE' => "v1,{$sig}",
        ],
        $body,
    )->assertOk();

    expect($log->fresh()->status)->toBe('bounced');
    expect($client->fresh()->email_bounced_at)->toBeNull();

    app()->setLocale('tr');
    $mail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_today',
        clientName: 'Avery',
        purchaseTitle: 'Audit',
        formattedAmount: '$100.00',
        dueDate: CarbonImmutable::parse('2025-05-10', 'UTC'),
        stage: 'd0',
    );
    expect($mail->render())->toContain('<html lang="tr">');
    app()->setLocale('en');
});

it('shows Hub explanation panel on login and register with dynamic free client limit, and not on forgot password or terms', function () {
    config()->set('plans.free.clients', 42);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Track your subscriptions and retainers, and get paid on time.')
        ->assertSee('Use your own invoices, or let Hub send simple ones for you (no tax). Need a tax invoice? Attach your official one.')
        ->assertSee('Free for up to 42 clients.');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Track your subscriptions and retainers, and get paid on time.')
        ->assertSee('Use your own invoices, or let Hub send simple ones for you (no tax). Need a tax invoice? Attach your official one.')
        ->assertSee('Free for up to 42 clients.');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertDontSee('Use your own invoices, or let Hub send simple ones for you (no tax).');

    $this->get(route('terms'))
        ->assertOk()
        ->assertDontSee("Hub isn't an invoicing app");
});

it('saves trimmed invoice numbers, logs activity, allows paid charges, refuses voided, isolates workspaces, and exports', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);

    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Audit',
        'type' => 'one_time',
        'amount_minor' => 50000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 50000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    app(MarkChargePaid::class)->handle($charge, $user);

    // Can edit invoice number on a paid charge and trims whitespace
    Livewire::actingAs($user)
        ->test('pages::charges.invoice-number-editor')
        ->call('openEditor', $charge->id)
        ->set('invoiceNumber', '  2026-014  ')
        ->call('save')
        ->assertHasNoErrors();

    expect($charge->fresh()->invoice_number)->toBe('2026-014');
    expect(Activity::withoutGlobalScope('workspace')
        ->where('subject_id', $purchase->id)
        ->where('event', 'charge.invoice_number_set')
        ->exists())->toBeTrue();

    // Client reminder shows Invoice no. row only when set
    $withInvoice = new ClientPaymentReminderMail($workspace, 'client_due_today', 'Acme', 'Audit', '$500.00', CarbonImmutable::parse('2025-05-10', 'UTC'), 'd0', invoiceNumber: '2026-014');
    $withInvoiceHtml = $withInvoice->render();
    expect($withInvoiceHtml)->toContain('Invoice no.')
        ->toContain('2026-014');

    $withoutInvoice = new ClientPaymentReminderMail($workspace, 'client_due_today', 'Acme', 'Audit', '$500.00', CarbonImmutable::parse('2025-05-10', 'UTC'), 'd0', invoiceNumber: null);
    expect($withoutInvoice->render())->not->toContain('Invoice no.');

    // Export includes invoice_number
    $zipPath = app(ExportWorkspaceData::class)->handle($workspace);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();
    $chargesCsv = $zip->getFromName('charges.csv');
    $zip->close();
    expect($chargesCsv)->toContain('invoice_number')->toContain('2026-014');

    // Voided charge refuses invoice number edit
    $voided = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'amount_minor' => 50000,
        'currency' => 'USD',
        'due_date' => '2025-06-10',
        'voided_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test('pages::charges.invoice-number-editor')
        ->call('openEditor', $voided->id)
        ->assertHasErrors(['invoiceNumber']);

    // Foreign workspace charge returns 404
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
    ]);
    $otherCharge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $otherWs->id,
        'purchase_id' => $otherPurchase->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    Livewire::actingAs($user)
        ->test('pages::charges.invoice-number-editor')
        ->call('openEditor', $otherCharge->id)
        ->assertNotFound();
});

it('lists uninvoiced upcoming charges in digest when invoice_reminders_enabled is on', function () {
    Mail::fake();

    $owner = User::factory()->create(['email' => 'owner@studio.test']);
    $workspace = Workspace::factory()->create([
        'name' => 'North Studio',
        'timezone' => 'UTC',
        'currency' => 'USD',
        'digest_enabled' => true,
        'invoice_reminders_enabled' => true,
    ]);
    $workspace->users()->attach($owner->id, ['role' => 'owner']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme']);
    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Retainer',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);

    $this->travelTo(CarbonImmutable::parse('2025-05-10 08:00:00', 'UTC'));

    // Uninvoiced charge due in 3 days (included)
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-13',
        'invoice_number' => null,
    ]);

    // Invoiced charge due in 4 days (excluded from Invoice these soon)
    $invoicedPurchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Already Invoiced Project',
        'type' => 'one_time',
        'amount_minor' => 20000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $invoicedPurchase->id,
        'sequence' => 0,
        'amount_minor' => 20000,
        'currency' => 'USD',
        'due_date' => '2025-05-14',
        'invoice_number' => 'INV-99',
        'invoice_sent_at' => now(),
    ]);

    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'digest',
        'user_id' => $owner->id,
        'recipient_email' => $owner->email,
        'dedupe_key' => "digest:{$workspace->id}:2025-05-10",
        'status' => 'queued',
    ]);

    app()->call([new SendOwnerDigestJob($log->id, '2025-05-10'), 'handle']);

    Mail::assertSent(OwnerDailyDigestMail::class, function (OwnerDailyDigestMail $mail): bool {
        $html = $mail->render();

        return $mail->sections['invoice_to_send']->count() === 1
            && str_contains($html, 'Due in next 7 days (1 needs an invoice)')
            && str_contains($html, 'Invoice not sent yet');
    });

    // When invoice items are the only content on OwnerDailyDigestMail, subject uses invoices to send count
    $invoiceOnlyDigest = new OwnerDailyDigestMail($workspace, '2025-05-10', [
        'overdue' => collect(),
        'due_today' => collect(),
        'invoice_to_send' => Charge::withoutGlobalScope('workspace')->whereNull('invoice_number')->with('purchase.client')->get(),
        'due_soon' => collect(),
        'deadlines' => collect(),
        'generated_yesterday' => collect(),
        'bounced_clients' => collect(),
        'failed_emails' => collect(),
    ]);
    expect($invoiceOnlyDigest->envelope()->subject)->toBe('North Studio: 1 invoice to send this week');
});

it('disables invoice reminder checkbox when daily digest is off and preserves stored value on save', function () {
    $owner = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'digest_enabled' => false,
        'invoice_reminders_enabled' => true,
    ]);
    $workspace->users()->attach($owner->id, ['role' => 'owner']);

    Livewire::actingAs($owner)
        ->test('pages::settings.reminders')
        ->assertSee('Needs the daily summary email.')
        ->set('invoiceRemindersEnabled', false)
        ->call('saveSettings')
        ->assertHasNoErrors();

    expect($workspace->fresh()->invoice_reminders_enabled)->toBeTrue();
});
