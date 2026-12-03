<?php

use App\Actions\MarkChargePaid;
use App\Jobs\SendClientReminderJob;
use App\Jobs\SendOwnerDigestJob;
use App\Mail\ClientPaymentReminderMail;
use App\Mail\OwnerDailyDigestMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\EmailDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

it('dispatches client reminders and owner digest once per dedupe_key and skips empty digests', function () {
    Mail::fake();
    Queue::fake();

    $user = User::factory()->create(['email' => 'owner@studio.test']);
    $workspace = Workspace::factory()->create([
        'name' => 'North Studio',
        'timezone' => 'UTC',
        'currency' => 'USD',
        'contact_email' => 'billing@studio.test',
        'digest_enabled' => true,
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2025-05-01 08:00:00', 'UTC'),
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Avery Chen',
        'email' => 'avery@client.test',
        'reminders_enabled' => true,
    ]);

    $this->travelTo(CarbonImmutable::parse('2025-05-01 09:00:00', 'UTC'));
    $purchase = Purchase::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'client_id' => $client->id,
        'title' => 'Brand Identity',
        'type' => 'one_time',
        'amount_minor' => 150000,
        'currency' => 'USD',
        'status' => 'active',
        'work_status' => 'in_progress',
        'internal_notes' => 'SECRET INTERNAL NOTE DO NOT LEAK',
    ]);
    $charge = Charge::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'purchase_id' => $purchase->id,
        'sequence' => 0,
        'amount_minor' => 150000,
        'currency' => 'USD',
        'due_date' => '2025-05-10',
        'created_at' => CarbonImmutable::parse('2025-05-01 09:00:00', 'UTC'),
    ]);

    // On May 7 (3 days before due date), running dispatcher twice queues only once per dedupe_key
    $this->travelTo(CarbonImmutable::parse('2025-05-07 08:00:00', 'UTC'));
    $dispatcher = app(EmailDispatcher::class);

    $first = $dispatcher->dispatchForWorkspace($workspace);
    $second = $dispatcher->dispatchForWorkspace($workspace);

    expect($first)->toBe(['digest_queued' => 1, 'reminders_queued' => 1]);
    expect($second)->toBe(['digest_queued' => 0, 'reminders_queued' => 0]);

    Queue::assertPushed(SendOwnerDigestJob::class, 1);
    Queue::assertPushed(SendClientReminderJob::class, 1);

    // Run the reminder job synchronously and verify mail content omits internal notes
    $reminderLog = EmailLog::withoutGlobalScope('workspace')
        ->where('dedupe_key', "client_due_soon:{$charge->id}:d-3")
        ->firstOrFail();

    app()->call([new SendClientReminderJob($reminderLog->id), 'handle']);

    Mail::assertSent(ClientPaymentReminderMail::class, function (ClientPaymentReminderMail $mail): bool {
        $html = html_entity_decode($mail->render(), ENT_QUOTES);

        return $mail->hasReplyTo('billing@studio.test')
            && str_contains($html, 'Brand Identity')
            && str_contains($html, "If you've already paid, thank you. You can ignore this email.")
            && str_contains($html, 'Sent on behalf of North Studio using Hub.')
            && ! str_contains($html, 'SECRET INTERNAL NOTE DO NOT LEAK')
            && ! str_contains($html, route('terms'))
            && ! str_contains($html, route('privacy'));
    });

    expect($reminderLog->fresh()->status)->toBe('sent');

    // Empty workspace digest is skipped (not sent)
    $emptyUser = User::factory()->create(['email' => 'empty@studio.test']);
    $emptyWs = Workspace::factory()->create(['digest_enabled' => true, 'client_reminders_enabled' => false]);
    $emptyWs->users()->attach($emptyUser->id, ['role' => 'owner']);

    $emptyResult = $dispatcher->dispatchForWorkspace($emptyWs);
    expect($emptyResult['digest_queued'])->toBe(1);

    $emptyLog = EmailLog::withoutGlobalScope('workspace')->where('workspace_id', $emptyWs->id)->firstOrFail();
    app()->call([new SendOwnerDigestJob($emptyLog->id, '2025-05-07'), 'handle']);

    Mail::assertNotSent(OwnerDailyDigestMail::class, fn (OwnerDailyDigestMail $mail): bool => $mail->hasTo('empty@studio.test'));
    expect($emptyLog->fresh()->status)->toBe('skipped');
});

it('re-checks eligibility before send and marks skipped when paid (R5) and records failures (R6)', function () {
    Mail::fake();

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create([
        'timezone' => 'UTC',
        'client_reminders_enabled' => true,
        'client_reminders_enabled_at' => CarbonImmutable::parse('2025-05-01 08:00:00', 'UTC'),
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Avery',
        'email' => 'avery@client.test',
    ]);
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
        'created_at' => CarbonImmutable::parse('2025-05-01 09:00:00', 'UTC'),
    ]);

    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'avery@client.test',
        'dedupe_key' => "client_due_today:{$charge->id}:d0",
        'status' => 'queued',
    ]);

    // Mark paid before the job executes -> R5 re-check marks log skipped and does not send
    app(MarkChargePaid::class)->handle($charge, $user);
    app()->call([new SendClientReminderJob($log->id), 'handle']);

    Mail::assertNothingSent();
    expect($log->fresh()->status)->toBe('skipped');

    // Simulate permanent job failure
    $failedLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_overdue',
        'charge_id' => $charge->id,
        'client_id' => $client->id,
        'recipient_email' => 'avery@client.test',
        'dedupe_key' => "client_overdue:{$charge->id}:o3",
        'status' => 'queued',
    ]);

    (new SendClientReminderJob($failedLog->id))->failed(new RuntimeException('SMTP 550 mailbox unavailable'));
    expect($failedLog->fresh()->status)->toBe('failed');
    expect($failedLog->fresh()->failure_reason)->toContain('SMTP 550');
});

it('runs hub:send-emails only for workspaces at local hour 08 and clears CurrentWorkspace', function () {
    Queue::fake();

    // At 2025-05-10 08:00:00 UTC:
    // - UTC workspace is at hour 08 -> queued
    // - America/New_York (UTC-4) is at hour 04 -> skipped
    $this->travelTo(CarbonImmutable::parse('2025-05-10 08:00:00', 'UTC'));

    $ownerUtc = User::factory()->create(['email' => 'utc@studio.test']);
    $wsUtc = Workspace::factory()->create(['timezone' => 'UTC', 'digest_enabled' => true]);
    $wsUtc->users()->attach($ownerUtc->id, ['role' => 'owner']);

    $ownerNy = User::factory()->create(['email' => 'ny@studio.test']);
    $wsNy = Workspace::factory()->create(['timezone' => 'America/New_York', 'digest_enabled' => true]);
    $wsNy->users()->attach($ownerNy->id, ['role' => 'owner']);

    Artisan::call('hub:send-emails');

    expect(EmailLog::withoutGlobalScope('workspace')->where('workspace_id', $wsUtc->id)->count())->toBe(1);
    expect(EmailLog::withoutGlobalScope('workspace')->where('workspace_id', $wsNy->id)->count())->toBe(0);
    expect(app(CurrentWorkspace::class)->get())->toBeNull();
});

it('manages reminder toggles, stamps client_reminders_enabled_at, renders previews, and rate-limits test emails', function () {
    Mail::fake();

    $user = User::factory()->create(['email' => 'owner@example.test']);
    $workspace = Workspace::factory()->create([
        'name' => 'Pixel Forge',
        'contact_email' => 'billing@pixelforge.test',
        'digest_enabled' => true,
        'client_reminders_enabled' => false,
    ]);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    Livewire::actingAs($user)
        ->test('pages::settings.reminders')
        ->assertSee('Monthly Retainer')
        ->set('clientRemindersEnabled', true)
        ->set('digestEnabled', false)
        ->call('saveSettings')
        ->assertHasNoErrors();

    $workspace->refresh();
    expect($workspace->client_reminders_enabled)->toBeTrue();
    expect($workspace->client_reminders_enabled_at)->not->toBeNull();
    expect($workspace->digest_enabled)->toBeFalse();

    // Send 5 test emails (allowed), 6th is rate-limited
    $component = Livewire::actingAs($user)->test('pages::settings.reminders');
    foreach (range(1, 5) as $i) {
        $component->call('sendTestEmail')->assertHasNoErrors();
    }
    $component->call('sendTestEmail')->assertHasErrors(['testEmail']);

    Mail::assertSent(ClientPaymentReminderMail::class, 5);
});
