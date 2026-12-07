<?php

use App\Actions\ExportWorkspaceData;
use App\Jobs\SendClientReminderJob;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Mail\WorkspaceExportReadyMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('renders distinct stage subjects, opening lines, preheader, plain text, and second-overdue logic', function () {
    Mail::fake();

    $workspace = Workspace::factory()->create([
        'name' => 'North Studio',
        'timezone' => 'UTC',
        'currency' => 'USD',
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2025-05-01 08:00:00', 'UTC'),
    ]);
    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Avery',
        'email' => 'avery@example.test',
    ]);
    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Retainer',
        'type' => 'one_time',
        'amount_minor' => 25000,
        'currency' => 'USD',
        'status' => 'active',
        'internal_notes' => 'DO NOT LEAK THIS',
    ]);
    $due = CarbonImmutable::parse('2025-05-10', 'UTC');

    $d3 = new ClientPaymentReminderMail($workspace, 'client_due_soon', 'Avery', 'Retainer', '$250.00', $due, 'd-3');
    expect($d3->envelope()->subject)->toContain('Upcoming payment: $250.00 due');
    $d3Html = html_entity_decode($d3->render(), ENT_QUOTES);
    expect($d3Html)->toContain('Just a reminder that your payment for')
        ->toContain('North Studio · Retainer')
        ->not->toContain('DO NOT LEAK THIS')
        ->not->toContain(route('terms'));
    expect($d3->content()->text)->toBe('mail.client-payment-reminder-text');

    $d0 = new ClientPaymentReminderMail($workspace, 'client_due_today', 'Avery', 'Retainer', '$250.00', $due, 'd0');
    expect($d0->envelope()->subject)->toBe('Payment due today: $250.00 for Retainer');
    expect(html_entity_decode($d0->render(), ENT_QUOTES))->toContain('is due today.');

    // First overdue vs second overdue via SendClientReminderJob
    $this->travelTo(CarbonImmutable::parse('2025-05-01 08:00:00', 'UTC'));
    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 25000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);
    $this->travelTo(CarbonImmutable::parse('2025-05-20 08:00:00', 'UTC'));

    $o10Log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_overdue',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'avery@example.test',
        'dedupe_key' => "client_overdue:{$charge->id}:o10",
        'status' => 'queued',
    ]);

    // No prior sent overdue email -> uses first overdue copy even on o10!
    app()->call([new SendClientReminderJob($o10Log->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        return str_starts_with((string) $mail->envelope()->subject, 'Payment reminder: $250.00 was due')
            && str_contains(html_entity_decode($mail->render(), ENT_QUOTES), "hasn't been received yet.");
    });

    // Now simulate a second overdue email when 1 earlier overdue email was already sent
    $secondLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_overdue',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'avery@example.test',
        'dedupe_key' => "client_overdue:{$charge->id}:o10-second",
        'status' => 'queued',
    ]);

    app()->call([new SendClientReminderJob($secondLog->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        return str_starts_with((string) $mail->envelope()->subject, 'Second reminder: $250.00 was due')
            && str_contains(html_entity_decode($mail->render(), ENT_QUOTES), 'Following up on our earlier reminder:');
    });
});

it('validates https payment_link, escapes payment_instructions, shows fallback, and exports workspace details', function () {
    Storage::fake('local');

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    // No How to pay block or reply-for-details line when neither payment_link nor payment_instructions is set
    $fallbackMail = new ClientPaymentReminderMail(
        $workspace,
        'client_due_today',
        'Avery',
        'Audit',
        '$100.00',
        CarbonImmutable::parse('2025-05-10', 'UTC'),
        'd0',
    );
    $fallbackHtml = html_entity_decode($fallbackMail->render(), ENT_QUOTES);
    expect($fallbackHtml)->not->toContain('How to pay')
        ->not->toContain('Reply to this email for payment details.');

    // Reject http:// payment_link
    Livewire::actingAs($user)
        ->test('pages::settings.invoices')
        ->set('paymentLink', 'http://insecure.example.com/pay')
        ->call('savePaymentDetails')
        ->assertHasErrors(['paymentLink']);

    // Save valid https payment_link & instructions with XSS attempt
    Livewire::actingAs($user)
        ->test('pages::settings.invoices')
        ->set('paymentLink', 'https://pay.example.com/studio')
        ->set('paymentInstructions', "Bank IBAN: DE00123\n<script>alert(1)</script>")
        ->call('savePaymentDetails')
        ->assertHasNoErrors();

    $workspace->refresh();

    $paidMail = new ClientPaymentReminderMail(
        $workspace,
        'client_due_today',
        'Avery',
        'Audit',
        '$100.00',
        CarbonImmutable::parse('2025-05-10', 'UTC'),
        'd0',
    );
    $html = $paidMail->render();
    expect($html)->toContain('https://pay.example.com/studio')
        ->toContain('Pay $100.00')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<script>alert(1)</script>');

    // Data export includes workspace.csv with payment details
    $zipPath = app(ExportWorkspaceData::class)->handle($workspace);
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($zipPath)))->toBeTrue();
    $wsCsv = $zip->getFromName('workspace.csv');
    $zip->close();
    expect($wsCsv)->toContain('https://pay.example.com/studio')->toContain('DE00123');

    // Export mail has plain-text view
    $exportMail = new WorkspaceExportReadyMail($workspace, 'https://hub.test/download');
    expect($exportMail->content()->text)->toBe('mail.workspace-export-ready-text');
});

it('builds digest subject with counts and caps sections at 10 with and N more link', function () {
    $workspace = Workspace::factory()->create(['name' => 'North Studio', 'currency' => 'USD', 'timezone' => 'UTC']);
    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Avery']);
    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Deal',
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $purchase->setRelation('client', $client);

    $overdueCharges = collect();
    foreach (range(1, 12) as $i) {
        $c = new Charge([
            'amount_minor' => 10000,
            'currency' => 'USD',
            'due_date' => '2025-05-01',
        ]);
        $c->setRelation('purchase', $purchase);
        $overdueCharges->push($c);
    }

    $dueTodayCharges = collect();
    $todayCharge = new Charge([
        'amount_minor' => 5000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);
    $todayCharge->setRelation('purchase', $purchase);
    $dueTodayCharges->push($todayCharge);

    $digest = new OwnerDailyDigestMail($workspace, '2025-05-10', [
        'overdue' => $overdueCharges,
        'due_today' => $dueTodayCharges,
        'due_soon' => collect(),
        'deadlines' => collect(),
        'generated_yesterday' => collect(),
        'bounced_clients' => collect(),
        'failed_emails' => collect(),
    ]);

    expect($digest->envelope()->subject)->toBe('North Studio: 12 overdue ($1,200.00), 1 due today ($50.00)');
    expect($digest->content()->text)->toBe('mail.owner-daily-digest-text');

    $html = html_entity_decode($digest->render(), ENT_QUOTES);
    expect($html)->toContain('and 2 more');
    expect($html)->toContain('9 days overdue');
});
