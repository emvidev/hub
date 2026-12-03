<?php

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
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

it('renders exact phase 11 opening, closing, status pill, and footer copy for all four reminder stages', function () {
    $workspace = Workspace::factory()->create(['name' => 'North Studio']);
    $due = CarbonImmutable::parse('2025-05-10', 'UTC');

    $d3 = new ClientPaymentReminderMail($workspace, 'client_due_soon', 'Avery', 'Retainer', '$250.00', $due, 'd-3');
    $d3Html = html_entity_decode($d3->render(), ENT_QUOTES);
    expect($d3Html)
        ->toContain('Hi Avery,')
        ->toContain('DUE IN 3 DAYS')
        ->toContain('Just a reminder that your payment for <strong>Retainer</strong> is due on')
        ->toContain("If you've already paid, thank you. You can ignore this email.")
        ->toContain('Sent on behalf of North Studio using Hub.');

    $d0 = new ClientPaymentReminderMail($workspace, 'client_due_today', 'Avery', 'Retainer', '$250.00', $due, 'd0');
    $d0Html = html_entity_decode($d0->render(), ENT_QUOTES);
    expect($d0Html)
        ->toContain('DUE TODAY')
        ->toContain('Your payment for <strong>Retainer</strong> is due today.')
        ->toContain("If you've already paid, thank you. You can ignore this email.");

    $firstOverdue = new ClientPaymentReminderMail($workspace, 'client_overdue', 'Avery', 'Retainer', '$250.00', $due, 'overdue', daysOverdue: 3, isSecondOverdue: false);
    $firstHtml = html_entity_decode($firstOverdue->render(), ENT_QUOTES);
    expect($firstHtml)
        ->toContain('3 DAYS OVERDUE')
        ->toContain('Our records show that your payment for <strong>Retainer</strong>, due on')
        ->toContain("hasn't been received yet.")
        ->toContain("If you've already paid, thank you, and please ignore this email. If you have any questions, just reply.");

    $secondOverdue = new ClientPaymentReminderMail($workspace, 'client_overdue', 'Avery', 'Retainer', '$250.00', $due, 'overdue', daysOverdue: 10, isSecondOverdue: true);
    $secondHtml = html_entity_decode($secondOverdue->render(), ENT_QUOTES);
    expect($secondHtml)
        ->toContain('10 DAYS OVERDUE')
        ->toContain('Following up on our earlier reminder: your payment for <strong>Retainer</strong> was due on')
        ->toContain('10 days ago.')
        ->toContain('If something is holding up the payment, just reply and let us know.');
});

it('removes forbidden opt-out and duplicate already-paid phrases from resources and tests', function () {
    $finder = (new Finder)
        ->files()
        ->in([resource_path(), base_path('tests')])
        ->name('*.php');

    foreach ($finder as $file) {
        if ($file->getFilename() === 'Phase11Test.php') {
            continue;
        }
        $contents = $file->getContents();
        expect($contents)->not->toContain("Don't want these reminders");
        expect($contents)->not->toContain('Already paid? Thank you, just reply');
    }
});

it('validates brand_color, applies luminance-based button text in client emails, and keeps owner emails in ink accent', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['name' => 'North Studio', 'currency' => 'USD']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Livewire::actingAs($user)
        ->test('pages::settings.workspace')
        ->set('brandColor', 'not-a-hex')
        ->call('updateWorkspaceSettings')
        ->assertHasErrors(['brandColor']);

    // Default (null brand_color) uses near-black ink accent (#18181b)
    $defaultMail = new ClientPaymentReminderMail(
        $workspace->fresh(),
        'client_due_today',
        'Avery',
        'Retainer',
        '$250.00',
        CarbonImmutable::parse('2025-05-10', 'UTC'),
        'd0',
    );
    expect($defaultMail->render())->toContain('background-color: #18181b');

    // Light brand_color (#fde047) -> dark button text (#18181b)
    $workspace->update([
        'brand_color' => '#fde047',
        'payment_link' => 'https://pay.example.com/studio',
    ]);
    $lightMail = new ClientPaymentReminderMail(
        $workspace->fresh(),
        'client_due_today',
        'Avery',
        'Retainer',
        '$250.00',
        CarbonImmutable::parse('2025-05-10', 'UTC'),
        'd0',
    );
    expect($lightMail->render())
        ->toContain('background-color: #fde047')
        ->toContain('color: #18181b; text-decoration: none; border-radius: 8px;');

    // Dark brand_color (#111827) -> white button text (#ffffff)
    $workspace->update(['brand_color' => '#111827']);
    $darkMail = new ClientPaymentReminderMail(
        $workspace->fresh(),
        'client_due_today',
        'Avery',
        'Retainer',
        '$250.00',
        CarbonImmutable::parse('2025-05-10', 'UTC'),
        'd0',
    );
    expect($darkMail->render())
        ->toContain('background-color: #111827')
        ->toContain('color: #ffffff; text-decoration: none; border-radius: 8px;');

    // Owner digest always uses ink accent (#18181b), never workspace brand_color
    $digest = new OwnerDailyDigestMail($workspace->fresh(), '2025-05-10', [
        'overdue' => collect(),
        'due_today' => collect(),
        'due_soon' => collect(),
        'deadlines' => collect(),
        'generated_yesterday' => collect(),
        'bounced_clients' => collect(),
        'failed_emails' => collect(),
    ]);
    $digestHtml = $digest->render();
    expect($digestHtml)
        ->toContain('background-color: #18181b')
        ->not->toContain('#111827');
});

it('renders export ready email and digest empty KPI state, preheader, failed row without raw error, and settings footer link', function () {
    $workspace = Workspace::factory()->create(['name' => 'North Studio', 'currency' => 'USD', 'timezone' => 'UTC']);

    $exportMail = new WorkspaceExportReadyMail($workspace, 'https://hub.test/export/123');
    expect($exportMail->envelope()->subject)->toBe('Your Hub data export is ready');
    expect($exportMail->render())
        ->toContain('Your export for North Studio is ready. It contains your clients, catalog, purchases and payments as CSV files.')
        ->toContain('Download export')
        ->toContain('This link expires in 24 hours, and you&#039;ll need to be logged in to use it.')
        ->not->toContain('signed');

    $client = Client::withoutGlobalScope('workspace')->create(['workspace_id' => $workspace->id, 'name' => 'Acme', 'email' => 'acme@example.test']);
    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Audit',
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-12',
    ]);
    $failedLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'purchase_id' => $purchase->id,
        'recipient_email' => 'acme@example.test',
        'dedupe_key' => 'failed-1',
        'status' => 'failed',
        'failure_reason' => 'SMTP 550 5.1.1 RAW_PROVIDER_ERROR',
    ]);
    $failedLog->setRelation('client', $client);
    $failedLog->setRelation('purchase', $purchase);

    $digest = new OwnerDailyDigestMail($workspace, '2025-05-10', [
        'overdue' => collect(),
        'due_today' => collect(),
        'due_soon' => collect([$charge->setRelation('purchase', $purchase->setRelation('client', $client))]),
        'deadlines' => collect(),
        'generated_yesterday' => collect(),
        'bounced_clients' => collect(),
        'failed_emails' => collect([$failedLog]),
    ]);
    $digestHtml = html_entity_decode($digest->render(), ENT_QUOTES);
    expect($digest->preheader)->toContain('Your daily summary for');
    expect($digestHtml)
        ->toContain('Nothing overdue or due today.')
        ->toContain("the reminder for Audit couldn't be delivered.")
        ->not->toContain('RAW_PROVIDER_ERROR')
        ->toContain(route('settings.reminders'));
});
