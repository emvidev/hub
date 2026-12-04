<?php

use App\Actions\IssueInvoice;
use App\Jobs\SendClientReminderJob;
use App\Mail\ClientInvoiceMail;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Mail\PlanExpiryNoticeMail;
use App\Mail\UpgradeRequestMail;
use App\Models\CatalogItem;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $workspaceOverrides
 * @return array{0: User, 1: Workspace}
 */
function createPhase27Owner(array $workspaceOverrides = []): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create($workspaceOverrides);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('evaluates free vs pro entitlements, expired pro, and timezone-scoped monthly invoice counts including voided', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-31 18:00:00', 'UTC')); // 2027-01-01 01:00 Asia/Jakarta

    [$owner, $workspace] = createPhase27Owner([
        'timezone' => 'Asia/Jakarta',
        'plan' => 'pro',
        'plan_expires_at' => now()->addDays(10),
    ]);

    $entitlements = app(PlanEntitlements::class);
    expect($workspace->effectivePlan())->toBe('pro')
        ->and($entitlements->allowsStyle($workspace, InvoiceSettings::TEMPLATE_CLASSIC))->toBeTrue()
        ->and($entitlements->showsHubBranding($workspace))->toBeFalse();

    // Expired Pro counts as Free
    $workspace->forceFill(['plan_expires_at' => now()->subMinute()])->save();
    expect($workspace->effectivePlan())->toBe('free')
        ->and($entitlements->allowsStyle($workspace, InvoiceSettings::TEMPLATE_CLASSIC))->toBeFalse()
        ->and($entitlements->allowsStyle($workspace, InvoiceSettings::TEMPLATE_PAYMENT_FIRST))->toBeTrue()
        ->and($entitlements->showsHubBranding($workspace))->toBeTrue();

    // Monthly invoice count includes voided in workspace timezone
    $inv1 = Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'number' => 'INV-2027-0001',
        'issued_on' => '2027-01-01',
        'status' => Invoice::STATUS_ISSUED,
    ]);
    $inv2 = Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'number' => 'INV-2027-0002',
        'issued_on' => '2027-01-01',
        'status' => Invoice::STATUS_VOID,
        'voided_at' => now(),
    ]);
    Invoice::factory()->create([
        'workspace_id' => $workspace->id,
        'number' => 'INV-2026-0099',
        'issued_on' => '2026-12-31',
        'status' => Invoice::STATUS_ISSUED,
    ]);

    expect($entitlements->hubInvoicesUsedThisMonth($workspace))->toBe(2);

    CarbonImmutable::setTestNow();
});

it('gates invoice styles on Free and falls back lapsed Pro new invoices to payment_first while preserving frozen invoices', function (): void {
    [$owner, $workspace] = createPhase27Owner([
        'plan' => 'pro',
        'plan_expires_at' => now()->addDays(10),
    ]);
    $settings = InvoiceSettings::factory()->enabled()->create([
        'workspace_id' => $workspace->id,
        'template' => InvoiceSettings::TEMPLATE_CLASSIC,
        'consent_accepted_by' => $owner->id,
    ]);

    $client = Client::factory()->create(['workspace_id' => $workspace->id]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $owner->id,
    ]);
    $charge1 = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'due_date' => $workspace->today()->addDays(2)->toDateString(),
    ]);
    $charge2 = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'due_date' => $workspace->today()->addDays(4)->toDateString(),
    ]);

    $proInvoice = app(IssueInvoice::class)->handle($charge1, $owner, manual: true);
    expect($proInvoice->snapshot['template'] ?? null)->toBe(InvoiceSettings::TEMPLATE_CLASSIC);

    // Pro lapses -> saved setting stays classic, but new invoice renders as payment_first
    $workspace->forceFill(['plan_expires_at' => now()->subDay()])->save();
    $lapsedInvoice = app(IssueInvoice::class)->handle($charge2, $owner, manual: true);
    expect($lapsedInvoice->snapshot['template'] ?? null)->toBe(InvoiceSettings::TEMPLATE_PAYMENT_FIRST)
        ->and($proInvoice->fresh()?->snapshot['template'] ?? null)->toBe(InvoiceSettings::TEMPLATE_CLASSIC);

    // Free cannot save classic or minimal in Settings -> Invoices
    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->set('template', InvoiceSettings::TEMPLATE_MINIMAL)
        ->call('saveSettings')
        ->assertHasErrors(['template']);
});

it('enforces the 10-invoice monthly limit on Free for auto and manual issuing while leaving uploads unlimited', function (): void {
    Mail::fake();
    Storage::fake('local');

    [$owner, $workspace] = createPhase27Owner([
        'plan' => 'free',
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

    $today = $workspace->today()->toDateString();
    for ($i = 1; $i <= 10; $i++) {
        Invoice::factory()->create([
            'workspace_id' => $workspace->id,
            'number' => sprintf('INV-2026-%04d', $i),
            'issued_on' => $today,
        ]);
    }

    // 11th automatic invoice is skipped, but reminder still sends
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $today,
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

    app()->call([new SendClientReminderJob($log->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, fn (ClientPaymentReminderMail $mail): bool => $mail->attachments() === []);
    expect($charge->fresh()?->invoice_number)->toBeNull();

    // Manual creation is blocked with upgrade message, while official PDF upload still works
    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $charge->id)
        ->assertHasErrors(['hubInvoiceLimit']);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openSendInvoice', $charge->id)
        ->set('invoicePdf', UploadedFile::fake()->create('official.pdf', 100, 'application/pdf'))
        ->call('sendInvoice')
        ->assertHasNoErrors();

    Mail::assertSent(ClientInvoiceMail::class);
});

it('shows Sent with Hub branding on Free and removes it on Pro across PDFs and client emails, never in digest', function (): void {
    [$owner, $freeWorkspace] = createPhase27Owner(['plan' => 'free', 'name' => 'Free Studio']);
    [$proOwner, $proWorkspace] = createPhase27Owner([
        'plan' => 'pro',
        'plan_expires_at' => now()->addMonth(),
        'name' => 'Pro Studio',
    ]);

    $freeReminderHtml = (new ClientPaymentReminderMail(
        workspace: $freeWorkspace,
        reminderType: 'client_due_today',
        clientName: 'Alex',
        purchaseTitle: 'Care',
        formattedAmount: '$100.00',
        dueDate: $freeWorkspace->today(),
        stage: 'd0',
    ))->render();

    $proReminderHtml = (new ClientPaymentReminderMail(
        workspace: $proWorkspace,
        reminderType: 'client_due_today',
        clientName: 'Alex',
        purchaseTitle: 'Care',
        formattedAmount: '$100.00',
        dueDate: $proWorkspace->today(),
        stage: 'd0',
    ))->render();

    expect($freeReminderHtml)->toContain('Sent with Hub')
        ->and($proReminderHtml)->not->toContain('Sent with Hub');

    $freeInvoiceText = view('mail.client-invoice-text', [
        'workspace' => $freeWorkspace,
        'clientName' => 'Alex',
        'clientBusinessName' => 'Acme',
        'forLabel' => 'Care',
        'introLabel' => 'Care',
        'formattedAmount' => '$100.00',
        'dueSummaryBox' => 'Dec 5, 2026',
        'invoiceNumber' => 'INV-1',
    ])->render();

    $proInvoiceText = view('mail.client-invoice-text', [
        'workspace' => $proWorkspace,
        'clientName' => 'Alex',
        'clientBusinessName' => 'Acme',
        'forLabel' => 'Care',
        'introLabel' => 'Care',
        'formattedAmount' => '$100.00',
        'dueSummaryBox' => 'Dec 5, 2026',
        'invoiceNumber' => 'INV-1',
    ])->render();

    expect($freeInvoiceText)->toContain('Sent with Hub')
        ->and($proInvoiceText)->not->toContain('Sent with Hub');

    $freePdfHtml = view('invoices.pdf', [
        'template' => InvoiceSettings::TEMPLATE_PAYMENT_FIRST,
        'number' => 'INV-1',
        'issuedOn' => 'Dec 5, 2026',
        'dueDate' => 'Dec 12, 2026',
        'showHubBranding' => true,
        'snapshot' => ['business_name' => 'Free Studio', 'client_name' => 'Acme', 'purchase_title' => 'Care', 'amount_minor' => 10000, 'currency' => 'USD'],
        'logoDataUri' => null,
        'isSample' => false,
    ])->render();

    $proPdfHtml = view('invoices.pdf', [
        'template' => InvoiceSettings::TEMPLATE_PAYMENT_FIRST,
        'number' => 'INV-1',
        'issuedOn' => 'Dec 5, 2026',
        'dueDate' => 'Dec 12, 2026',
        'showHubBranding' => false,
        'snapshot' => ['business_name' => 'Pro Studio', 'client_name' => 'Acme', 'purchase_title' => 'Care', 'amount_minor' => 10000, 'currency' => 'USD'],
        'logoDataUri' => null,
        'isSample' => false,
    ])->render();

    expect($freePdfHtml)->toContain('Sent with Hub')
        ->and($proPdfHtml)->not->toContain('Sent with Hub');

    $digestHtml = (new OwnerDailyDigestMail(
        workspace: $freeWorkspace,
        localDate: $freeWorkspace->today()->toDateString(),
        sections: [
            'overdue' => collect(),
            'due_today' => collect(),
            'invoice_to_send' => collect(),
            'due_soon' => collect(),
            'deadlines' => collect(),
            'generated_yesterday' => collect(),
            'bounced_clients' => collect(),
            'failed_emails' => collect(),
        ],
        showInvoiceLimitNotice: true,
    ))->render();

    expect(html_entity_decode($digestHtml, ENT_QUOTES | ENT_HTML5))
        ->toContain("You've used your 10 Hub invoices this month")
        ->not->toContain('Sent with Hub');
});

it('displays usage meters on Plan tab, emails admin on upgrade request, rate-limits, and blocks members', function (): void {
    Mail::fake();
    config()->set('hub.admin_email', 'founder@hub.test');

    [$owner, $workspace] = createPhase27Owner();
    $member = User::factory()->create();
    $workspace->users()->attach($member->id, ['role' => 'member']);

    Client::factory()->count(2)->create(['workspace_id' => $workspace->id]);
    CatalogItem::factory()->count(1)->create(['workspace_id' => $workspace->id]);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.plan')
        ->assertSee('2/25')
        ->assertSee('1/25')
        ->assertSee('IDR 99.000 / month')
        ->call('openConfirmModal')
        ->assertSet('showConfirmModal', true)
        ->call('requestUpgrade')
        ->assertSet('upgradeRequested', true);

    Mail::assertSent(UpgradeRequestMail::class, fn (UpgradeRequestMail $mail): bool => $mail->hasTo('founder@hub.test'));

    // 2nd and 3rd succeed, 4th is rate-limited
    Livewire::test('pages::settings.plan')->call('requestUpgrade')->assertHasNoErrors();
    Livewire::test('pages::settings.plan')->call('requestUpgrade')->assertHasNoErrors();
    Livewire::test('pages::settings.plan')->call('requestUpgrade')->assertHasErrors(['upgrade']);

    // Member cannot request upgrade
    $this->actingAs($member);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.plan')
        ->assertSet('canManage', false)
        ->call('requestUpgrade')
        ->assertForbidden();
});

it('manages workspace plans via hub:plan command', function (): void {
    [$owner, $ws1] = createPhase27Owner(['name' => 'Studio One']);
    $ws2 = Workspace::factory()->create(['name' => 'Studio Two']);
    $ws2->users()->attach($owner->id, ['role' => 'owner']);

    // Unknown email fails
    $this->artisan('hub:plan', ['email' => 'missing@example.test', 'plan' => 'pro'])
        ->assertFailed();

    // Multiple owned workspaces without --workspace fails non-interactively
    $this->artisan('hub:plan', ['email' => $owner->email, 'plan' => 'pro', '--no-interaction' => true])
        ->assertFailed();

    // Upgrade ws1 for 1 month
    $this->artisan('hub:plan', ['email' => $owner->email, 'plan' => 'pro', '--workspace' => $ws1->id, '--months' => 1])
        ->assertSuccessful();

    $firstExpiry = $ws1->fresh()?->plan_expires_at;
    expect($firstExpiry)->not->toBeNull();

    // Early renewal extends from the later date (firstExpiry)
    $this->artisan('hub:plan', ['email' => $owner->email, 'plan' => 'pro', '--workspace' => $ws1->id, '--months' => 2])
        ->assertSuccessful();

    $secondExpiry = $ws1->fresh()?->plan_expires_at;
    expect($secondExpiry?->greaterThan($firstExpiry->addMonth()))->toBeTrue();

    // Downgrade to free
    $this->artisan('hub:plan', ['email' => $owner->email, 'plan' => 'free', '--workspace' => $ws1->id])
        ->assertSuccessful();

    expect($ws1->fresh()?->effectivePlan())->toBe('free');
});

it('sends 7-day and expiry-day plan notices once via hub:plans:check', function (): void {
    Mail::fake();

    [$owner1, $expiringSoon] = createPhase27Owner([
        'timezone' => 'UTC',
        'plan' => 'pro',
        'plan_expires_at' => now()->addDays(7),
    ]);
    [$owner2, $expiredToday] = createPhase27Owner([
        'timezone' => 'UTC',
        'plan' => 'pro',
        'plan_expires_at' => now(),
    ]);

    $this->artisan('hub:plans:check')->assertSuccessful();
    $this->artisan('hub:plans:check')->assertSuccessful();

    Mail::assertSent(PlanExpiryNoticeMail::class, 2);
    Mail::assertSent(PlanExpiryNoticeMail::class, fn (PlanExpiryNoticeMail $mail): bool => $mail->kind === 'expiring_7d' && $mail->hasTo($owner1->email));
    Mail::assertSent(PlanExpiryNoticeMail::class, fn (PlanExpiryNoticeMail $mail): bool => $mail->kind === 'expired' && $mail->hasTo($owner2->email));
});

it('ignores mass assignment of plan and plan_expires_at on Workspace', function (): void {
    [, $workspace] = createPhase27Owner();

    $workspace->update([
        'plan' => 'pro',
        'plan_expires_at' => now()->addYear(),
    ]);

    $fresh = $workspace->fresh();
    expect($fresh?->plan)->toBe('free')
        ->and($fresh?->plan_expires_at)->toBeNull()
        ->and($fresh?->effectivePlan())->toBe('free');
});

it('extends Pro without month overflow from January 31 to February', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-01-31 10:00:00', 'UTC'));

    [$owner, $workspace] = createPhase27Owner();

    $this->artisan('hub:plan', [
        'email' => $owner->email,
        'plan' => 'pro',
        '--workspace' => $workspace->id,
        '--months' => 1,
    ])->assertSuccessful();

    $expiresAt = $workspace->fresh()?->plan_expires_at;
    expect($expiresAt?->toDateString())->toBe('2026-02-28');

    $this->travelBack();
});
