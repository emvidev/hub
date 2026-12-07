<?php

use App\Jobs\SendClientReminderJob;
use App\Mail\ClientInvoiceMail;
use App\Mail\ClientPaymentReminderMail;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $workspaceOverrides
 * @return array{0: User, 1: Workspace, 2: Client}
 */
function createPhase35Setup(array $workspaceOverrides = [], bool $invoicesEnabled = false): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $workspace = Workspace::factory()->create(array_merge([
        'timezone' => 'UTC',
        'contact_email' => 'billing@studio.test',
    ], $workspaceOverrides));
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

it('saves bank details and payment-links switch in Settings Invoices whether Hub invoices are on or off and shows empty warning', function (): void {
    [$user, $workspace] = createPhase35Setup(invoicesEnabled: false);
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // Works with Hub invoices OFF
    Livewire::test('pages::settings.invoices')
        ->assertSee('How clients pay you')
        ->assertDontSee('Add bank details or turn on payment links.')
        ->set('paymentInstructions', 'BCA 123 456 7890 a.n. Studio')
        ->set('acceptsPaymentLinks', true)
        ->call('savePaymentDetails')
        ->assertHasNoErrors();

    expect($workspace->fresh()?->payment_instructions)->toBe('BCA 123 456 7890 a.n. Studio')
        ->and($workspace->fresh()?->accepts_payment_links)->toBeTrue();

    expect(Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('event', 'invoice_settings.payment_details_updated')
        ->exists())->toBeTrue();

    // When Hub invoices are ON and bank details are empty and switch is off, shows warning callout
    InvoiceSettings::forWorkspace($workspace)->update(['enabled' => true]);
    $workspace->update(['payment_instructions' => null, 'accepts_payment_links' => false]);

    Livewire::test('pages::settings.invoices')
        ->assertSee('Add bank details or turn on payment links.')
        ->set('paymentInstructions', 'Mandiri 999 888')
        ->call('savePaymentDetails')
        ->assertHasNoErrors()
        ->assertDontSee('Add bank details or turn on payment links.');
});

it('removes payment detail fields from Settings Reminders and shows read-only summary', function (): void {
    [$user, $workspace] = createPhase35Setup([
        'payment_instructions' => 'BCA 123 456 7890',
        'accepts_payment_links' => true,
    ]);
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.reminders')
        ->assertSee('BCA 123 456 7890')
        ->assertSee('Payment links: per invoice')
        ->assertSee('Edit in Settings → Invoices')
        ->assertDontSee('Payment link (optional, https only)');

    // When empty, shows "No payment details yet."
    $workspace->update(['payment_instructions' => null, 'accepts_payment_links' => false]);
    Livewire::test('pages::settings.reminders')
        ->assertSee('No payment details yet.');
});

it('handles Create invoice with bank vs link choice, validates https link, and snapshots Charge paymentDetails', function (): void {
    Queue::fake();
    [$user, $workspace, $client] = createPhase35Setup([
        'payment_instructions' => 'BCA 123 456 7890',
        'accepts_payment_links' => true,
    ], invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);
    $bankCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->toDateString(),
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // 1. Bank choice -> snapshot has instructions only (no link), charge saves bank + null link
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $bankCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_BANK)
        ->call('issueAndSendInvoice')
        ->assertHasNoErrors();

    $bankInvoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $bankCharge->id)->first();
    expect($bankCharge->fresh()?->payment_method)->toBe(Charge::PAYMENT_METHOD_BANK)
        ->and($bankCharge->fresh()?->payment_link)->toBeNull()
        ->and($bankInvoice?->snapshot['payment_instructions'] ?? null)->toBe('BCA 123 456 7890')
        ->and($bankInvoice?->snapshot['payment_link'] ?? null)->toBeNull();

    // 2. Link choice -> requires valid https URL, snapshot has link only (no instructions)
    $linkCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => $workspace->today()->toDateString(),
    ]);

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $linkCharge->id)
        ->set('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->set('invoicePaymentLink', '')
        ->call('issueAndSendInvoice')
        ->assertHasErrors(['invoicePaymentLink'])
        ->set('invoicePaymentLink', 'http://not-https.test/1')
        ->call('issueAndSendInvoice')
        ->assertHasErrors(['invoicePaymentLink'])
        ->set('invoicePaymentLink', 'https://xendit.co/inv/unique-123')
        ->call('issueAndSendInvoice')
        ->assertHasNoErrors();

    $linkInvoice = Invoice::withoutGlobalScope('workspace')->where('charge_id', $linkCharge->id)->first();
    expect($linkCharge->fresh()?->payment_method)->toBe(Charge::PAYMENT_METHOD_LINK)
        ->and($linkCharge->fresh()?->payment_link)->toBe('https://xendit.co/inv/unique-123')
        ->and($linkInvoice?->snapshot['payment_instructions'] ?? null)->toBeNull()
        ->and($linkInvoice?->snapshot['payment_link'] ?? null)->toBe('https://xendit.co/inv/unique-123');
});

it('saves payment choice in upload modal and uses charge choice in invoice and reminder emails', function (): void {
    Storage::fake('local');
    Mail::fake();

    [$user, $workspace, $client] = createPhase35Setup([
        'payment_instructions' => 'BCA 123 456 7890',
        'accepts_payment_links' => true,
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => now()->subDays(10),
    ]);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->subDays(3)->toDateString(),
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    $pdf = UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf');

    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openSendInvoice', $charge->id)
        ->set('invoicePdf', $pdf)
        ->set('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->set('invoicePaymentLink', 'https://midtrans.com/pay/abc')
        ->call('sendInvoice')
        ->assertHasNoErrors();

    $charge->refresh();
    expect($charge->payment_method)->toBe(Charge::PAYMENT_METHOD_LINK)
        ->and($charge->payment_link)->toBe('https://midtrans.com/pay/abc');

    Mail::assertSent(ClientInvoiceMail::class, function (ClientInvoiceMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'https://midtrans.com/pay/abc')
            && ! str_contains($html, 'BCA 123 456 7890');
    });

    // Later reminder for that charge also uses charge's link choice (no bank details)
    $reminderLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'purchase_id' => $purchase->id,
        'charge_id' => $charge->id,
        'type' => 'client_overdue',
        'dedupe_key' => 'p35-rem-'.$charge->id,
        'recipient_email' => $client->email,
        'status' => 'queued',
    ]);

    $this->travel(1)->day();
    SendClientReminderJob::dispatchSync($reminderLog->id);
    $this->travelBack();

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'https://midtrans.com/pay/abc')
            && ! str_contains($html, 'BCA 123 456 7890');
    });
});

it('keeps null payment_method backward compatible and initializes the control across all 4 cases', function (): void {
    [$user, $workspace, $client] = createPhase35Setup([
        'payment_instructions' => 'Bank ABC 111',
        'payment_link' => 'https://pay.studio.test/default',
        'accepts_payment_links' => true,
    ], invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // Null choice -> returns both instructions and link
    $nullCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
    ]);
    expect($nullCharge->paymentDetails($workspace))->toBe([
        'instructions' => 'Bank ABC 111',
        'link' => 'https://pay.studio.test/default',
    ]);

    // Case 1: charge's saved choice (link) takes precedence even when bank details exist
    $savedLinkCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'kind' => Charge::KIND_FULL,
        'payment_method' => Charge::PAYMENT_METHOD_LINK,
        'payment_link' => 'https://pay.studio.test/custom',
    ]);
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $savedLinkCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->assertSet('invoicePaymentLink', 'https://pay.studio.test/custom');

    // Case 2: bank details exist (no saved choice) -> starts on bank
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $nullCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_BANK);

    // Case 3: no bank details, switch on -> starts on link with empty link
    $workspace->update(['payment_instructions' => null, 'accepts_payment_links' => true]);
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $nullCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->assertSet('invoicePaymentLink', '');

    // Case 4: neither exists (no bank details, switch off) -> starts on bank
    $workspace->update(['payment_instructions' => null, 'accepts_payment_links' => false]);
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $nullCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_BANK);
});
