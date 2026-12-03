<?php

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
use App\Services\ReminderPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('tags reminder mail with email_log_id metadata and log type', function () {
    $workspace = new Workspace(['name' => 'North Studio', 'contact_email' => 'billing@studio.test']);
    $mail = new ClientPaymentReminderMail(
        workspace: $workspace,
        reminderType: 'client_due_soon',
        clientName: 'Avery',
        purchaseTitle: 'Retainer',
        formattedAmount: '$100.00',
        dueDate: CarbonImmutable::parse('2025-05-10', 'UTC'),
        stage: 'd-3',
        emailLogId: '01JLOG0000000000000000001',
    );

    $envelope = $mail->envelope();
    expect($envelope->metadata)->toBe(['email_log_id' => '01JLOG0000000000000000001']);
    expect($envelope->tags)->toBe(['client_due_soon']);
});

it('returns 404 when postmark webhook credentials are not configured and 401 when invalid', function () {
    config()->set('services.postmark.webhook_username', null);
    config()->set('services.postmark.webhook_password', null);

    $this->postJson(route('webhooks.postmark'), ['RecordType' => 'Bounce'])->assertNotFound();

    config()->set('services.postmark.webhook_username', 'pm-user');
    config()->set('services.postmark.webhook_password', 'pm-secret');

    $this->postJson(route('webhooks.postmark'), ['RecordType' => 'Bounce'])->assertUnauthorized();

    $this->withBasicAuth('pm-user', 'wrong-pass')
        ->postJson(route('webhooks.postmark'), ['RecordType' => 'Bounce'])
        ->assertUnauthorized();
});

it('handles hard bounce, spam complaint, soft bounce, unknown metadata, cross-tenant isolation, and idempotency', function () {
    config()->set('services.postmark.webhook_username', 'pm-user');
    config()->set('services.postmark.webhook_password', 'pm-secret');

    $workspaceA = Workspace::factory()->create(['timezone' => 'UTC', 'client_reminders_enabled' => true]);
    $workspaceB = Workspace::factory()->create(['timezone' => 'UTC', 'client_reminders_enabled' => true]);

    $clientA = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceA->id,
        'name' => 'Avery A',
        'email' => 'shared@example.test',
    ]);
    $clientB = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceB->id,
        'name' => 'Avery B',
        'email' => 'shared@example.test',
    ]);

    $purchaseA = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceA->id,
        'client_id' => $clientA->id,
        'title' => 'Retainer A',
        'type' => 'one_time',
        'amount_minor' => 10000,
        'currency' => 'USD',
        'status' => 'active',
    ]);
    $chargeA = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceA->id,
        'purchase_id' => $purchaseA->id,
        'sequence' => 0,
        'amount_minor' => 10000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
    ]);

    $logA = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceA->id,
        'type' => 'client_due_today',
        'charge_id' => $chargeA->id,
        'client_id' => $clientA->id,
        'recipient_email' => 'shared@example.test',
        'dedupe_key' => "client_due_today:{$chargeA->id}:d0",
        'status' => 'sent',
    ]);

    // Soft bounce -> 200, no change
    $this->withBasicAuth('pm-user', 'pm-secret')
        ->postJson(route('webhooks.postmark'), [
            'RecordType' => 'Bounce',
            'Type' => 'SoftBounce',
            'Metadata' => ['email_log_id' => $logA->id],
            'Description' => 'Mailbox full',
        ])
        ->assertOk();

    expect($logA->fresh()->status)->toBe('sent');
    expect($clientA->fresh()->email_bounced_at)->toBeNull();

    // Unknown metadata -> 200, no change
    $this->withBasicAuth('pm-user', 'pm-secret')
        ->postJson(route('webhooks.postmark'), [
            'RecordType' => 'Bounce',
            'Type' => 'HardBounce',
            'Metadata' => ['email_log_id' => '01UNKNOWN00000000000000000'],
            'Description' => 'Unknown user',
        ])
        ->assertOk();

    expect($clientA->fresh()->email_bounced_at)->toBeNull();
    expect($clientB->fresh()->email_bounced_at)->toBeNull();

    // Hard bounce -> log bounced, clientA bounced, activity logged, clientB untouched
    $this->withBasicAuth('pm-user', 'pm-secret')
        ->postJson(route('webhooks.postmark'), [
            'RecordType' => 'Bounce',
            'Type' => 'HardBounce',
            'Metadata' => ['email_log_id' => $logA->id],
            'Description' => '550 5.1.1 User unknown',
        ])
        ->assertOk();

    expect($logA->fresh()->status)->toBe('bounced');
    expect($logA->fresh()->failure_reason)->toContain('550 5.1.1');
    expect($clientA->fresh()->email_bounced_at)->not->toBeNull();
    expect($clientB->fresh()->email_bounced_at)->toBeNull();
    expect(Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspaceA->id)
        ->where('event', 'client.email_bounced')
        ->count())->toBe(1);

    // Repeated webhook is idempotent
    $this->withBasicAuth('pm-user', 'pm-secret')
        ->postJson(route('webhooks.postmark'), [
            'RecordType' => 'Bounce',
            'Type' => 'HardBounce',
            'Metadata' => ['email_log_id' => $logA->id],
            'Description' => '550 5.1.1 User unknown',
        ])
        ->assertOk();
    expect(Activity::withoutGlobalScope('workspace')->where('event', 'client.email_bounced')->count())->toBe(1);

    // ReminderPlanner skips bounced client
    $chargeLoaded = Charge::withoutGlobalScope('workspace')->with(['workspace', 'purchase.client'])->findOrFail($chargeA->id);
    expect(app(ReminderPlanner::class)->planForCharge($chargeLoaded, CarbonImmutable::parse('2025-05-10', 'UTC')))->toBeNull();

    // Spam complaint -> status complained
    $logB = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspaceB->id,
        'type' => 'client_due_today',
        'client_id' => $clientB->id,
        'recipient_email' => 'shared@example.test',
        'dedupe_key' => 'client_due_today:other:d0',
        'status' => 'sent',
    ]);

    $this->withBasicAuth('pm-user', 'pm-secret')
        ->postJson(route('webhooks.postmark'), [
            'RecordType' => 'SpamComplaint',
            'Metadata' => ['email_log_id' => $logB->id],
            'Description' => 'Marked as spam',
        ])
        ->assertOk();

    expect($logB->fresh()->status)->toBe('complained');
    expect($clientB->fresh()->email_bounced_at)->not->toBeNull();
});

it('clears email_bounced_at only when email changes, shows bounced badges, and includes bounces in owner digest', function () {
    Mail::fake();

    $user = User::factory()->create(['email' => 'owner@studio.test']);
    $workspace = Workspace::factory()->create(['timezone' => 'UTC', 'digest_enabled' => true]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $this->travelTo(CarbonImmutable::parse('2025-05-09 14:00:00', 'UTC'));

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Bounced Co',
        'email' => 'dead@bounced.test',
        'email_bounced_at' => now(),
    ]);

    // Visible on clients index and client show
    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->assertSee('Email bounced');

    Livewire::actingAs($user)
        ->test('pages::clients.show', ['client' => $client])
        ->assertSee('Email bounced')
        ->assertSee('Reminders to this client are paused because their email bounced.');

    // Owner digest on May 10 includes client bounced on May 9 even if no other sections have items
    $this->travelTo(CarbonImmutable::parse('2025-05-10 08:00:00', 'UTC'));
    $digestLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'digest',
        'user_id' => $user->id,
        'recipient_email' => $user->email,
        'dedupe_key' => "digest:{$workspace->id}:2025-05-10",
        'status' => 'queued',
    ]);

    app()->call([new SendOwnerDigestJob($digestLog->id, '2025-05-10'), 'handle']);

    Mail::assertSent(OwnerDailyDigestMail::class, function (OwnerDailyDigestMail $mail): bool {
        $html = $mail->render();

        return str_contains($html, 'Bounced emails') && str_contains($html, 'Bounced Co');
    });

    // Saving the same email keeps email_bounced_at
    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('email', 'dead@bounced.test')
        ->call('saveClient')
        ->assertHasNoErrors();

    expect($client->fresh()->email_bounced_at)->not->toBeNull();

    // Changing to a new email clears email_bounced_at
    Livewire::actingAs($user)
        ->test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('email', 'fresh@bounced.test')
        ->call('saveClient')
        ->assertHasNoErrors();

    expect($client->fresh()->email_bounced_at)->toBeNull();
});
