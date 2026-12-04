<?php

use App\Actions\ExportWorkspaceData;
use App\Actions\IssueInvoice;
use App\Actions\VoidInvoice;
use App\Jobs\SendClientReminderJob;
use App\Jobs\SendHubInvoiceJob;
use App\Mail\ClientInvoiceMail;
use App\Mail\ClientPaymentReminderMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\InvoiceNumberAllocator;
use App\Services\InvoicePdfRenderer;
use App\Support\ActionRateLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $workspaceOverrides
 * @return array{0: User, 1: Workspace}
 */
function createWorkspaceOwner(array $workspaceOverrides = []): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create($workspaceOverrides);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('enforces consent checkboxes, records consent with version and user, and blocks members', function (): void {
    [$owner, $workspace] = createWorkspaceOwner();

    $member = User::factory()->create();
    $workspace->users()->attach($member->id, ['role' => 'member']);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->call('requestToggleEnabled')
        ->assertSet('showConsentModal', true)
        ->set('consentNoTax', true)
        ->set('consentOfficialInvoice', true)
        ->set('consentResponsible', false)
        ->call('confirmEnable')
        ->assertHasErrors(['consentResponsible']);

    expect(InvoiceSettings::forWorkspace($workspace)->enabled)->toBeFalse();

    Livewire::test('pages::settings.invoices')
        ->set('consentNoTax', true)
        ->set('consentOfficialInvoice', true)
        ->set('consentResponsible', true)
        ->call('confirmEnable')
        ->assertHasNoErrors()
        ->assertSet('enabled', true);

    $settings = InvoiceSettings::forWorkspace($workspace)->fresh();
    expect($settings?->enabled)->toBeTrue()
        ->and($settings?->consent_version)->toBe(InvoiceSettings::CONSENT_VERSION)
        ->and($settings?->consent_accepted_by)->toBe($owner->id)
        ->and($settings?->consent_accepted_at)->not->toBeNull();

    $this->actingAs($member);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->assertSet('canManage', false)
        ->call('saveSettings')
        ->assertForbidden();
});

it('allocates numbers across formats, padding, timezone resets, collisions, and voids', function (): void {
    [$owner, $workspace] = createWorkspaceOwner([
        'timezone' => 'Asia/Jakarta',
    ]);
    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-31 18:00:00', 'UTC')); // 2027-01-01 01:00 Asia/Jakarta

    $allocator = app(InvoiceNumberAllocator::class);
    $settings = InvoiceSettings::forWorkspace($workspace);

    $settings->update([
        'enabled' => true,
        'consent_accepted_at' => now(),
        'consent_version' => InvoiceSettings::CONSENT_VERSION,
        'consent_accepted_by' => $owner->id,
        'prefix' => 'HUB-',
        'number_format' => InvoiceSettings::FORMAT_PREFIX_SEQ,
        'sequence_padding' => 3,
        'sequence_reset' => InvoiceSettings::RESET_NEVER,
        'next_sequence' => 1,
    ]);
    expect($allocator->allocate($workspace))->toBe('HUB-001');

    $settings->update([
        'number_format' => InvoiceSettings::FORMAT_PREFIX_YEAR_SEQ,
        'sequence_padding' => 5,
        'sequence_reset' => InvoiceSettings::RESET_YEARLY,
        'next_sequence' => 1,
        'sequence_period' => '2026',
    ]);
    expect($allocator->allocate($workspace))->toBe('HUB-2027-00001');

    $settings->update([
        'number_format' => InvoiceSettings::FORMAT_PREFIX_YEARMONTH_SEQ,
        'sequence_padding' => 4,
        'sequence_reset' => InvoiceSettings::RESET_MONTHLY,
        'next_sequence' => 7,
        'sequence_period' => '2026-12',
    ]);
    expect($allocator->allocate($workspace))->toBe('HUB-202701-0001');

    // Hand-typed collision is skipped
    $client = Client::factory()->create(['workspace_id' => $workspace->id]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $owner->id,
    ]);
    Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'invoice_number' => 'HUB-202701-0002',
    ]);
    expect($allocator->allocate($workspace))->toBe('HUB-202701-0003');

    // Voided invoice number is never reused
    $charge2 = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'due_date' => '2027-01-10',
    ]);
    $issued = app(IssueInvoice::class)->handle($charge2, $owner, manual: true);
    expect($issued->number)->toBe('HUB-202701-0004');
    app(VoidInvoice::class)->handle($issued, $owner);
    expect($allocator->allocate($workspace))->toBe('HUB-202701-0005');

    // Next number in settings cannot go back over an already used number
    Livewire::test('pages::settings.invoices')
        ->set('nextSequence', 1)
        ->call('saveSettings')
        ->assertHasErrors(['nextSequence']);

    CarbonImmutable::setTestNow();
});

it('auto-issues and attaches PDF on first client email and respects guard conditions', function (): void {
    Mail::fake();
    [$owner, $workspace] = createWorkspaceOwner([
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => now()->subDays(10),
    ]);
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
        'reminders_enabled' => true,
    ]);

    // Recurring d-3 auto-issues
    $recurring = Purchase::factory()->recurring('monthly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'auto_invoice' => true,
        'created_by' => $owner->id,
    ]);
    $d3Charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $recurring->id,
        'due_date' => $workspace->today()->addDays(3)->toDateString(),
    ]);
    $d3Log = EmailLog::factory()->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'charge_id' => $d3Charge->id,
        'client_id' => $client->id,
        'recipient_email' => $client->email,
        'dedupe_key' => "charge:{$d3Charge->id}:d-3",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($d3Log->id), 'handle']);

    $d3Charge->refresh();
    expect($d3Charge->invoice_number)->not->toBeNull()
        ->and($d3Charge->invoice_sent_at)->not->toBeNull();

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail) use ($d3Charge): bool {
        return $mail->attachedInvoiceNumber === $d3Charge->invoice_number
            && count($mail->attachments()) === 1;
    });

    // auto_invoice = false skips issuing
    $noAuto = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'auto_invoice' => false,
        'created_by' => $owner->id,
    ]);
    $d0Charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $noAuto->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->toDateString(),
    ]);
    $d0Log = EmailLog::factory()->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $d0Charge->id,
        'client_id' => $client->id,
        'recipient_email' => $client->email,
        'dedupe_key' => "charge:{$d0Charge->id}:d0",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($d0Log->id), 'handle']);

    expect($d0Charge->fresh()?->invoice_number)->toBeNull();
});

it('still sends the reminder if PDF rendering throws during auto-issue', function (): void {
    Mail::fake();
    [$owner, $workspace] = createWorkspaceOwner([
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => now()->subDays(10),
    ]);
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
        'reminders_enabled' => true,
    ]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'auto_invoice' => true,
        'created_by' => $owner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->toDateString(),
    ]);
    $log = EmailLog::factory()->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => $client->email,
        'dedupe_key' => "charge:{$charge->id}:d0",
        'status' => 'queued',
    ]);

    $failingRenderer = Mockery::mock(InvoicePdfRenderer::class);
    $failingRenderer->shouldReceive('render')->once()->andThrow(new RuntimeException('PDF failed'));
    app()->instance(InvoicePdfRenderer::class, $failingRenderer);

    app()->call([new SendClientReminderJob($log->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, fn (ClientPaymentReminderMail $mail): bool => $mail->attachments() === []);
    expect($log->fresh()?->status)->toBe('sent')
        ->and($charge->fresh()?->invoice_sent_at)->toBeNull();

    $issuedInvoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $charge->id)->first();
    expect($issuedInvoice)->not->toBeNull()
        ->and($issuedInvoice?->sent_at)->toBeNull();
});

it('keeps sent timestamps null when mailer throws and attaches the same invoice on retry', function (): void {
    [$owner, $workspace] = createWorkspaceOwner([
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => now()->subDays(10),
    ]);
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
        'reminders_enabled' => true,
    ]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'auto_invoice' => true,
        'created_by' => $owner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->toDateString(),
    ]);
    $log = EmailLog::factory()->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => $client->email,
        'dedupe_key' => "charge:{$charge->id}:d0",
        'status' => 'queued',
    ]);

    $originalMailManager = Mail::getFacadeRoot();
    Mail::shouldReceive('to')
        ->once()
        ->andThrow(new RuntimeException('SMTP connection failed'));

    expect(fn () => app()->call([new SendClientReminderJob($log->id), 'handle']))
        ->toThrow(RuntimeException::class, 'SMTP connection failed');

    $invoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $charge->id)->firstOrFail();
    expect($invoice->sent_at)->toBeNull()
        ->and($charge->fresh()?->invoice_sent_at)->toBeNull()
        ->and($log->fresh()?->status)->toBe('queued');

    // Retry with working mailer reuses the exact same invoice (no second number)
    Mail::swap($originalMailManager);
    Mail::fake();
    app()->call([new SendClientReminderJob($log->id), 'handle']);

    expect(Invoice::withoutGlobalScope('workspace')->where('charge_id', $charge->id)->count())->toBe(1)
        ->and($invoice->fresh()?->sent_at)->not->toBeNull()
        ->and($charge->fresh()?->invoice_sent_at)->not->toBeNull();

    Mail::assertSent(ClientPaymentReminderMail::class, fn (ClientPaymentReminderMail $mail): bool => $mail->attachedInvoiceNumber === $invoice->number && count($mail->attachments()) === 1);
});

it('auto-invoices a recurring charge on its first client email even when d-3 was skipped', function (): void {
    Mail::fake();
    [$owner, $workspace] = createWorkspaceOwner([
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => now()->subDays(10),
    ]);
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
        'reminders_enabled' => true,
    ]);
    $recurring = Purchase::factory()->recurring('monthly')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'auto_invoice' => true,
        'anchor_date' => $workspace->today()->toDateString(),
        'created_by' => $owner->id,
    ]);
    $d0Charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $recurring->id,
        'due_date' => $workspace->today()->toDateString(),
    ]);
    $d0Log = EmailLog::factory()->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $d0Charge->id,
        'client_id' => $client->id,
        'recipient_email' => $client->email,
        'dedupe_key' => "charge:{$d0Charge->id}:d0",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($d0Log->id), 'handle']);

    $d0Charge->refresh();
    expect($d0Charge->invoice_number)->not->toBeNull()
        ->and($d0Charge->invoice_sent_at)->not->toBeNull();

    Mail::assertSent(ClientPaymentReminderMail::class, fn (ClientPaymentReminderMail $mail): bool => $mail->attachedInvoiceNumber === $d0Charge->invoice_number && count($mail->attachments()) === 1);
});

it('queues manual Hub invoice sends and enforces the hourly rate limit', function (): void {
    Queue::fake();
    [$owner, $workspace] = createWorkspaceOwner();
    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
    ]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $owner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->addDays(2)->toDateString(),
    ]);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $charge->id)
        ->call('issueAndSendInvoice')
        ->assertHasNoErrors();

    Queue::assertPushed(SendHubInvoiceJob::class, 1);

    $invoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $charge->id)->firstOrFail();

    for ($i = 0; $i < 29; $i++) {
        ActionRateLimiter::hitOrFail('send-invoice', $workspace->id, 30);
    }

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('resendHubInvoice', $invoice->id)
        ->assertDispatched('notify');

    Queue::assertPushed(SendHubInvoiceJob::class, 1);
});

it('supports manual issue, resend, void, re-issue, workspace-scoped PDF download, and snapshot isolation', function (): void {
    Mail::fake();
    [$owner, $workspace] = createWorkspaceOwner(['currency' => 'USD']);
    [$otherOwner, $otherWorkspace] = createWorkspaceOwner();

    InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'name' => 'Original Client Name',
        'email' => 'client@example.test',
    ]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'amount_minor' => 250000,
        'currency' => 'USD',
        'created_by' => $owner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'amount_minor' => 250000,
        'currency' => 'USD',
        'due_date' => $workspace->today()->addDays(5)->toDateString(),
    ]);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $charge->id)
        ->assertSet('showCreateInvoiceModal', true)
        ->call('issueAndSendInvoice')
        ->assertSet('showCreateInvoiceModal', false);

    Mail::assertSent(ClientInvoiceMail::class, fn (ClientInvoiceMail $mail): bool => count($mail->attachments()) === 1);

    $invoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $charge->id)->firstOrFail();

    // PDF download works for own workspace and 404s for another workspace
    $this->actingAs($owner)
        ->get(route('invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($otherOwner);
    app(CurrentWorkspace::class)->set($otherWorkspace);
    $this->get(route('invoices.pdf', $invoice))->assertNotFound();

    // Snapshot preserves original client name after rename & PDF HTML has no-tax disclaimer
    $client->update(['name' => 'Renamed Client Name']);
    $html = view('invoices.pdf', [
        'number' => $invoice->number,
        'issuedOn' => $invoice->issued_on->format('M j, Y'),
        'dueDate' => $invoice->due_date?->format('M j, Y'),
        'snapshot' => $invoice->snapshot,
        'logoDataUri' => null,
        'isSample' => false,
    ])->render();

    expect($html)->toContain($invoice->number)
        ->toContain('$2,500.00')
        ->toContain('Original Client Name')
        ->not->toContain('Renamed Client Name')
        ->toContain('This invoice does not include VAT or other taxes and is not a tax invoice.');

    $withoutDisclaimer = str_replace('This invoice does not include VAT or other taxes and is not a tax invoice.', '', $html);
    expect($withoutDisclaimer)->not->toContain('VAT');

    // Resend, void, and issue a new one
    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('resendHubInvoice', $invoice->id)
        ->call('voidHubInvoice', $invoice->id);

    expect($invoice->fresh()?->status)->toBe(Invoice::STATUS_VOID)
        ->and($charge->fresh()?->invoice_number)->toBeNull();

    $charge->forceFill(['invoice_sent_at' => null])->save();
    $secondInvoice = app(IssueInvoice::class)->handle($charge->fresh(), $owner, manual: true);
    expect($secondInvoice->number)->not->toBe($invoice->number);
});

it('includes invoices.csv in workspace export', function (): void {
    Storage::fake('local');
    [$owner, $workspace] = createWorkspaceOwner();

    $invoice = Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'number' => 'INV-2026-0099',
    ]);

    $relativePath = app(ExportWorkspaceData::class)->handle($workspace);
    $fullPath = Storage::disk('local')->path($relativePath);

    $zip = new ZipArchive;
    expect($zip->open($fullPath))->toBeTrue();
    $csv = $zip->getFromName('invoices.csv');
    $zip->close();

    expect($csv)->toBeString()
        ->toContain('number,status,issued_on,due_date,client,purchase,amount,currency,sent_at')
        ->toContain('INV-2026-0099');
});
