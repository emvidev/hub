<?php

use App\Actions\CreatePurchase;
use App\Jobs\SendClientInvoiceJob;
use App\Jobs\SendClientReminderJob;
use App\Jobs\SendOwnerDigestJob;
use App\Mail\ClientInvoiceMail;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('validates pdf only and max 5mb and blocks missing or bounced client emails', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $noEmailClient = Client::factory()->create(['workspace_id' => $workspace->id, 'email' => null]);
    $noEmailPurchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $noEmailClient->id,
        'title' => 'No Email Job',
        'type' => 'one_time',
        'amount_minor' => 50000,
    ]);
    $noEmailCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $noEmailPurchase->id)->firstOrFail();

    $validPdf = UploadedFile::fake()->create('INV-001.pdf', 100, 'application/pdf');

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $noEmailPurchase])
        ->call('openSendInvoice', $noEmailCharge->id)
        ->set('invoicePdf', $validPdf)
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);

    $bouncedClient = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'bounced@client.test',
        'email_bounced_at' => now(),
    ]);
    $bouncedPurchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $bouncedClient->id,
        'title' => 'Bounced Job',
        'type' => 'one_time',
        'amount_minor' => 50000,
    ]);
    $bouncedCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $bouncedPurchase->id)->firstOrFail();

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $bouncedPurchase])
        ->call('openSendInvoice', $bouncedCharge->id)
        ->set('invoicePdf', $validPdf)
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);

    $goodClient = Client::factory()->create(['workspace_id' => $workspace->id, 'email' => 'sari@kopisenja.test']);
    $goodPurchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $goodClient->id,
        'title' => 'Good Job',
        'type' => 'one_time',
        'amount_minor' => 50000,
    ]);
    $goodCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $goodPurchase->id)->firstOrFail();

    $nonPdf = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $goodPurchase])
        ->call('openSendInvoice', $goodCharge->id)
        ->set('invoicePdf', $nonPdf)
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);

    $tooLargePdf = UploadedFile::fake()->create('huge.pdf', 5200, 'application/pdf');
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $goodPurchase])
        ->call('openSendInvoice', $goodCharge->id)
        ->set('invoicePdf', $tooLargePdf)
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);
});

it('sends invoice email with pdf attached, deletes file on success and failure, prunes stale files, and enforces rate limit', function () {
    Storage::fake('local');
    Mail::fake();
    Queue::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'name' => 'Northstar Studio',
        'contact_email' => 'billing@northstar.test',
        'currency' => 'USD',
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Kopi Senja',
        'contact_name' => 'Sari Wulandari',
        'email' => 'sari@kopisenja.test',
    ]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Brand Identity',
        'type' => 'one_time',
        'amount_minor' => 150000,
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();

    $pdf = UploadedFile::fake()->create('INV-2026-014.pdf', 120, 'application/pdf');

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openSendInvoice', $charge->id)
        ->set('sendInvoiceNumber', 'INV-2026-014')
        ->set('invoicePdf', $pdf)
        ->call('sendInvoice')
        ->assertHasNoErrors();

    expect($charge->fresh()->invoice_number)->toBe('INV-2026-014');

    $log = EmailLog::withoutGlobalScope('workspace')
        ->where('charge_id', $charge->id)
        ->where('type', EmailLog::TYPE_CLIENT_INVOICE)
        ->firstOrFail();

    expect($log->attachment_name)->toBe('INV-2026-014.pdf')
        ->and($log->recipient_email)->toBe('sari@kopisenja.test');

    $storedFiles = Storage::disk('local')->allFiles('outgoing-invoices');
    expect($storedFiles)->toHaveCount(1);
    $storedPath = $storedFiles[0];

    // Run job synchronously -> sends mail with attachment & replyTo, sets invoice_sent_at, deletes file
    app()->call([new SendClientInvoiceJob($log->id, $storedPath), 'handle']);

    Mail::assertSent(ClientInvoiceMail::class, function (ClientInvoiceMail $mail): bool {
        return $mail->hasTo('sari@kopisenja.test')
            && $mail->hasReplyTo('billing@northstar.test')
            && $mail->envelope()->subject === 'Invoice INV-2026-014 from Northstar Studio'
            && $mail->attachmentName === 'INV-2026-014.pdf'
            && $mail->attachmentPath !== null;
    });

    expect(Storage::disk('local')->exists($storedPath))->toBeFalse()
        ->and($charge->fresh()->invoice_sent_at)->not->toBeNull()
        ->and($log->fresh()->status)->toBe('sent');

    // "Send again" works
    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase->fresh()])
        ->assertSee('Send again')
        ->call('openSendInvoice', $charge->id)
        ->set('invoicePdf', UploadedFile::fake()->create('INV-2026-014-v2.pdf', 120, 'application/pdf'))
        ->call('sendInvoice')
        ->assertHasNoErrors();

    // Final failure deletes the file and marks failed
    $secondFiles = Storage::disk('local')->allFiles('outgoing-invoices');
    expect($secondFiles)->toHaveCount(1);
    $secondLog = EmailLog::withoutGlobalScope('workspace')
        ->where('charge_id', $charge->id)
        ->where('type', EmailLog::TYPE_CLIENT_INVOICE)
        ->latest('id')
        ->firstOrFail();

    (new SendClientInvoiceJob($secondLog->id, $secondFiles[0]))->failed(new RuntimeException('SMTP rejected'));
    expect(Storage::disk('local')->exists($secondFiles[0]))->toBeFalse()
        ->and($secondLog->fresh()->status)->toBe('failed');

    // Prune deletes outgoing-invoices older than 24 hours
    Storage::disk('local')->put('outgoing-invoices/old.pdf', '%PDF-1.4');
    touch(Storage::disk('local')->path('outgoing-invoices/old.pdf'), now()->subHours(25)->getTimestamp());
    Artisan::call('hub:prune-exports');
    expect(Storage::disk('local')->exists('outgoing-invoices/old.pdf'))->toBeFalse();

    // Rate limit: 30 sends per workspace per hour
    foreach (range(1, 28) as $ignored) {
        Livewire::actingAs($user)
            ->test('pages::purchases.show', ['purchase' => $purchase->fresh()])
            ->call('openSendInvoice', $charge->id)
            ->set('invoicePdf', UploadedFile::fake()->create('INV.pdf', 50, 'application/pdf'))
            ->call('sendInvoice')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase->fresh()])
        ->call('openSendInvoice', $charge->id)
        ->set('invoicePdf', UploadedFile::fake()->create('INV.pdf', 50, 'application/pdf'))
        ->call('sendInvoice')
        ->assertHasErrors(['invoicePdf']);
});

it('opens send invoice sheet after marking delivered and closes on Not now without sending', function () {
    Queue::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create(['workspace_id' => $workspace->id, 'email' => 'sari@kopisenja.test']);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Deposit Job',
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_DEPOSIT,
        'deposit_amount_minor' => 30000,
        'amount_minor' => 100000,
    ]);

    Livewire::actingAs($user)
        ->test('pages::purchases.show', ['purchase' => $purchase])
        ->call('updateWorkStatus', Purchase::WORK_DELIVERED)
        ->assertSet('showSendInvoiceModal', true)
        ->assertSet('sendInvoiceModalTitle', 'Send the invoice for the balance?')
        ->set('showSendInvoiceModal', false);

    Queue::assertNotPushed(SendClientInvoiceJob::class);
});

it('renders Payment request card in reminders with conditional invoice sent line and digest nudge', function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-05-10 08:00:00', 'UTC'));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'name' => 'Northstar Studio',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2026-05-01', 'UTC'),
        'digest_enabled' => true,
        'invoice_reminders_enabled' => true,
        'contact_email' => 'billing@northstar.test',
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);
    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Kopi Senja',
        'contact_name' => 'Sari',
        'email' => 'sari@kopisenja.test',
    ]);

    $purchase = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Monthly Care',
        'type' => 'recurring',
        'frequency' => 'monthly',
        'anchor_date' => '2026-05-13',
        'amount_minor' => 35000,
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $purchase->id)->firstOrFail();

    // Before invoice sent: Payment request card has no "We sent you the invoice" line
    $logBefore = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'sari@kopisenja.test',
        'dedupe_key' => "p22_before:{$charge->id}",
        'status' => 'queued',
    ]);
    app()->call([new SendClientReminderJob($logBefore->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        $html = html_entity_decode($mail->render(), ENT_QUOTES);

        return str_contains($html, 'Payment request')
            && str_contains($html, 'Northstar Studio')
            && str_contains($html, 'Kopi Senja')
            && ! str_contains($html, 'We sent you the invoice on');
    });

    // Digest shows "Invoice not sent yet" and deep link ?send-invoice={charge}
    $digestLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'digest',
        'user_id' => $user->id,
        'recipient_email' => 'billing@northstar.test',
        'dedupe_key' => 'p22_digest:2026-05-10',
        'status' => 'queued',
    ]);
    app()->call([new SendOwnerDigestJob($digestLog->id, '2026-05-10'), 'handle']);

    Mail::assertSent(OwnerDailyDigestMail::class, function (OwnerDailyDigestMail $mail) use ($purchase, $charge): bool {
        $html = html_entity_decode($mail->render(), ENT_QUOTES);

        return str_contains($html, 'Invoice not sent yet')
            && str_contains($html, 'send-invoice='.$charge->id)
            && str_contains($html, $purchase->id);
    });

    // After invoice sent: reminder includes "We sent you the invoice on 10 May"
    Mail::fake();
    $charge->update(['invoice_sent_at' => CarbonImmutable::parse('2026-05-10 09:00:00', 'UTC')]);

    $logAfter = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'sari@kopisenja.test',
        'dedupe_key' => "p22_after:{$charge->id}",
        'status' => 'queued',
    ]);
    app()->call([new SendClientReminderJob($logAfter->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        $html = html_entity_decode($mail->render(), ENT_QUOTES);

        return str_contains($html, 'Payment request')
            && str_contains($html, 'We sent you the invoice on');
    });
});

it('skips automatic reminders on the same local day an invoice was sent without burning later stages', function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-05-10 14:00:00', 'UTC'));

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
        'email' => 'sari@kopisenja.test',
    ]);

    // 1. Delivered and invoice sent the same day -> no "due today" reminder
    $withInvoice = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'With Invoice Job',
        'type' => 'one_time',
        'work_status' => Purchase::WORK_DELIVERED,
        'amount_minor' => 50000,
    ]);
    $withInvoiceCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $withInvoice->id)->firstOrFail();
    $withInvoiceCharge->update(['invoice_sent_at' => CarbonImmutable::parse('2026-05-10 13:30:00', 'UTC')]);

    // 2. Delivered without an invoice -> "due today" is sent
    $withoutInvoice = app(CreatePurchase::class)->handle($workspace, $user, [
        'client_id' => $client->id,
        'title' => 'Without Invoice Job',
        'type' => 'one_time',
        'work_status' => Purchase::WORK_DELIVERED,
        'amount_minor' => 50000,
    ]);
    $withoutInvoiceCharge = Charge::withoutGlobalScope('workspace')->where('purchase_id', $withoutInvoice->id)->firstOrFail();

    Artisan::call('hub:send-emails');

    expect(EmailLog::withoutGlobalScope('workspace')->where('charge_id', $withInvoiceCharge->id)->where('type', 'client_due_today')->exists())->toBeFalse()
        ->and(EmailLog::withoutGlobalScope('workspace')->where('charge_id', $withoutInvoiceCharge->id)->where('type', 'client_due_today')->exists())->toBeTrue();

    // 3. Invoice sent on day 0 -> +3 overdue reminder is still sent on day 3
    $this->travelTo(CarbonImmutable::parse('2026-05-13 08:00:00', 'UTC'));
    Artisan::call('hub:send-emails');

    expect(EmailLog::withoutGlobalScope('workspace')->where('charge_id', $withInvoiceCharge->id)->where('type', 'client_overdue')->where('dedupe_key', "client_overdue:{$withInvoiceCharge->id}:o3")->exists())->toBeTrue();
});
