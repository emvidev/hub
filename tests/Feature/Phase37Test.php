<?php

use App\Jobs\SendClientReminderJob;
use App\Mail\ClientPaymentReminderMail;
use App\Models\Activity;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\InvoiceSettings;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

function createPhase37Setup(array $workspaceOverrides = [], bool $invoicesEnabled = false): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(array_merge([
        'timezone' => 'Asia/Jakarta',
        'currency' => 'IDR',
        'plan' => 'pro',
        'plan_expires_at' => now()->addMonth(),
        'contact_email' => 'billing@studio.test',
    ], $workspaceOverrides));
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    if ($invoicesEnabled) {
        InvoiceSettings::forWorkspace($workspace)->update([
            'enabled' => true,
            'consent_accepted_at' => now(),
            'consent_version' => InvoiceSettings::CONSENT_VERSION,
            'consent_accepted_by' => $user->id,
        ]);
    }

    $client = Client::factory()->create([
        'workspace_id' => $workspace->id,
        'email' => 'client@example.test',
        'reminders_enabled' => true,
    ]);

    return [$user, $workspace, $client];
}

it('turns accepts_payment_links on in the migration only for workspaces with a saved link', function (): void {
    $migration = require database_path('migrations/2026_12_07_051717_add_accepts_payment_links_to_workspaces_table.php');

    $migration->down();

    $withLinkId = (string) Str::ulid();
    $withoutLinkId = (string) Str::ulid();
    $withWhitespaceId = (string) Str::ulid();

    DB::table('workspaces')->insert([
        [
            'id' => $withLinkId,
            'name' => 'With Link',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'plan' => 'free',
            'payment_link' => 'https://pay.example.test/old',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => $withoutLinkId,
            'name' => 'Without Link',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'plan' => 'free',
            'payment_link' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'id' => $withWhitespaceId,
            'name' => 'Whitespace Link',
            'currency' => 'USD',
            'timezone' => 'UTC',
            'plan' => 'free',
            'payment_link' => '   ',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $migration->up();

    expect((bool) DB::table('workspaces')->where('id', $withLinkId)->value('accepts_payment_links'))->toBeTrue()
        ->and((bool) DB::table('workspaces')->where('id', $withoutLinkId)->value('accepts_payment_links'))->toBeFalse()
        ->and((bool) DB::table('workspaces')->where('id', $withWhitespaceId)->value('accepts_payment_links'))->toBeFalse();
});

it('saves the switch in Settings Invoices, removes default-link input, and shows/removes saved link from before', function (): void {
    [$user, $workspace] = createPhase37Setup([
        'payment_link' => 'https://pay.studio.test/legacy',
        'accepts_payment_links' => false,
    ]);
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.invoices')
        ->assertDontSee('Default payment link (optional)')
        ->assertSee('I also accept payment links')
        ->assertSee("You'll paste the link for each invoice when you send it.")
        ->assertSee('Saved link from before: https://pay.studio.test/legacy. Used only for older payments.')
        ->set('acceptsPaymentLinks', true)
        ->call('savePaymentDetails')
        ->assertHasNoErrors();

    expect($workspace->fresh()?->accepts_payment_links)->toBeTrue()
        ->and($workspace->fresh()?->payment_link)->toBe('https://pay.studio.test/legacy');

    Livewire::test('pages::settings.invoices')
        ->call('removeSavedPaymentLink')
        ->assertHasNoErrors()
        ->assertDontSee('Saved link from before:');

    expect($workspace->fresh()?->payment_link)->toBeNull();
    expect(Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('event', 'invoice_settings.saved_payment_link_removed')
        ->exists())->toBeTrue();
});

it('shows warning in Settings Invoices only when Hub invoices are on, bank details are empty, and switch is off', function (): void {
    [$user, $workspace] = createPhase37Setup([
        'payment_instructions' => null,
        'accepts_payment_links' => false,
    ], invoicesEnabled: true);
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // Empty bank details + switch off -> warning shown
    Livewire::test('pages::settings.invoices')
        ->assertSee('Add bank details or turn on payment links.');

    // Empty bank details + switch on -> warning hidden
    $workspace->update(['accepts_payment_links' => true]);
    Livewire::test('pages::settings.invoices')
        ->assertDontSee('Add bank details or turn on payment links.');

    // Bank details present + switch off -> warning hidden
    $workspace->update(['payment_instructions' => 'BCA 123', 'accepts_payment_links' => false]);
    Livewire::test('pages::settings.invoices')
        ->assertDontSee('Add bank details or turn on payment links.');
});

it('hides payment choice control in both modals when switch is off and saves method as bank', function (): void {
    Queue::fake();
    Storage::fake('local');
    Mail::fake();

    [$user, $workspace, $client] = createPhase37Setup([
        'payment_instructions' => 'BCA 123 456',
        'payment_link' => 'https://pay.studio.test/legacy',
        'accepts_payment_links' => false,
    ], invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);
    $chargeA = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'due_date' => $workspace->today()->toDateString(),
    ]);
    $chargeB = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => $workspace->today()->toDateString(),
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // Create invoice preview modal
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $chargeA->id)
        ->assertDontSee('How should the client pay?')
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_BANK)
        ->call('issueAndSendInvoice')
        ->assertHasNoErrors();

    expect($chargeA->fresh()?->payment_method)->toBe(Charge::PAYMENT_METHOD_BANK)
        ->and($chargeA->fresh()?->payment_link)->toBeNull();

    // Upload PDF modal
    $pdf = UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf');
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openSendInvoice', $chargeB->id)
        ->assertDontSee('How should the client pay?')
        ->set('invoicePdf', $pdf)
        ->call('sendInvoice')
        ->assertHasNoErrors();

    expect($chargeB->fresh()?->payment_method)->toBe(Charge::PAYMENT_METHOD_BANK)
        ->and($chargeB->fresh()?->payment_link)->toBeNull();
});

it('shows control when switch is on, leaves link empty despite legacy link, and fills saved link on resend', function (): void {
    [$user, $workspace, $client] = createPhase37Setup([
        'payment_instructions' => null,
        'payment_link' => 'https://pay.studio.test/legacy',
        'accepts_payment_links' => true,
    ], invoicesEnabled: true);

    $purchase = Purchase::factory()->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'created_by' => $user->id,
        'type' => 'one_time',
        'payment_terms' => Purchase::TERMS_FULL,
    ]);
    $freshCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
    ]);
    $resendingCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'kind' => Charge::KIND_BALANCE,
        'payment_method' => Charge::PAYMENT_METHOD_LINK,
        'payment_link' => 'https://xendit.co/inv/charge-specific',
    ]);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    // Fresh charge starts on link (since no bank details) with empty link (never legacy link)
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openCreateInvoicePreview', $freshCharge->id)
        ->assertSee('How should the client pay?')
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->assertSet('invoicePaymentLink', '');

    // Re-sending the same charge fills in its own saved link
    Livewire::test('pages::purchases.show', ['purchase' => $purchase])
        ->call('openSendInvoice', $resendingCharge->id)
        ->assertSet('invoicePaymentMethod', Charge::PAYMENT_METHOD_LINK)
        ->assertSet('invoicePaymentLink', 'https://xendit.co/inv/charge-specific');
});

it('never falls back to workspace payment_link for link charges, but keeps null-method charges showing legacy link in reminders', function (): void {
    Mail::fake();

    [$user, $workspace, $client] = createPhase37Setup([
        'payment_instructions' => 'BCA 123',
        'payment_link' => 'https://pay.studio.test/legacy',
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

    $linkChargeWithoutOwnLink = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'kind' => Charge::KIND_FULL,
        'payment_method' => Charge::PAYMENT_METHOD_LINK,
        'payment_link' => null,
    ]);

    expect($linkChargeWithoutOwnLink->paymentDetails($workspace))->toBe([
        'instructions' => null,
        'link' => null,
    ]);

    $nullMethodCharge = Charge::factory()->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 1,
        'kind' => Charge::KIND_BALANCE,
        'due_date' => $workspace->today()->subDays(3)->toDateString(),
        'payment_method' => null,
        'payment_link' => null,
    ]);

    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'purchase_id' => $purchase->id,
        'charge_id' => $nullMethodCharge->id,
        'type' => 'client_overdue',
        'dedupe_key' => 'p37-null-'.$nullMethodCharge->id,
        'recipient_email' => $client->email,
        'status' => 'queued',
    ]);

    SendClientReminderJob::dispatchSync($log->id);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'https://pay.studio.test/legacy')
            && str_contains($html, 'BCA 123');
    });
});

it('displays app version from config', function (): void {
    [$user, $workspace] = createPhase37Setup();
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    $version = (string) config('hub.version');
    expect($version)->not->toBeEmpty();

    $this->get(route('about'))
        ->assertOk()
        ->assertSee("Hub {$version}");

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee("Hub {$version}");
});
