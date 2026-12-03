<?php

use App\Mail\ClientPaymentReminderMail;
use App\Models\Activity;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

function postResendWebhook(
    object $testCase,
    array $payload,
    string $rawSecret,
    ?int $timestamp = null,
    ?string $signatureHeaderOverride = null,
    string $svixId = 'msg_test_1',
): TestResponse {
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $ts = (string) ($timestamp ?? time());
    $sig = base64_encode(hash_hmac('sha256', "{$svixId}.{$ts}.{$body}", $rawSecret, true));

    return $testCase->call(
        'POST',
        route('webhooks.resend'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SVIX_ID' => $svixId,
            'HTTP_SVIX_TIMESTAMP' => $ts,
            'HTTP_SVIX_SIGNATURE' => $signatureHeaderOverride ?? "v1,{$sig}",
        ],
        $body,
    );
}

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

it('stores provider_message_id on MessageSent when X-Resend-Email-ID and email_log_id metadata are present', function () {
    $workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Avery',
        'email' => 'avery@example.test',
    ]);
    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'client_id' => $client->id,
        'recipient_email' => 'avery@example.test',
        'dedupe_key' => 'resend-msg-sent-test',
        'status' => 'sent',
    ]);

    $email = (new Email)
        ->from('hello@hub.test')
        ->to('avery@example.test')
        ->subject('Reminder')
        ->text('Body');
    $email->getHeaders()->add(new MetadataHeader('email_log_id', $log->id));
    $email->getHeaders()->addTextHeader('X-Resend-Email-ID', 're_abc123_xyz');

    $symfonySent = new SymfonySentMessage($email, new Envelope(new Address('hello@hub.test'), [new Address('avery@example.test')]));
    event(new MessageSent(new SentMessage($symfonySent)));

    expect($log->fresh()->provider_message_id)->toBe('re_abc123_xyz');

    // Emails without email_log_id are safely ignored
    $plainEmail = (new Email)
        ->from('hello@hub.test')
        ->to('other@example.test')
        ->subject('Verify')
        ->text('Body');
    $plainEmail->getHeaders()->addTextHeader('X-Resend-Email-ID', 're_ignored_999');
    $plainSent = new SymfonySentMessage($plainEmail, new Envelope(new Address('hello@hub.test'), [new Address('other@example.test')]));
    event(new MessageSent(new SentMessage($plainSent)));

    expect(EmailLog::withoutGlobalScope('workspace')->where('provider_message_id', 're_ignored_999')->exists())->toBeFalse();
});

it('returns 404 when resend webhook secret is missing and 401 for wrong signature or stale timestamp', function () {
    config()->set('services.resend.webhook_secret', null);

    $this->postJson(route('webhooks.resend'), ['type' => 'email.bounced'])->assertNotFound();

    $rawSecret = 'resend-secret-bytes-for-testing-123';
    config()->set('services.resend.webhook_secret', 'whsec_'.base64_encode($rawSecret));

    // Wrong signature -> 401
    postResendWebhook($this, ['type' => 'email.bounced'], $rawSecret, signatureHeaderOverride: 'v1,invalid-signature')
        ->assertUnauthorized();

    // Old timestamp (> 5 minutes) -> 401
    postResendWebhook($this, ['type' => 'email.bounced'], $rawSecret, timestamp: time() - 400)
        ->assertUnauthorized();

    // Valid signature among multiple space-separated v1 entries -> 200
    $payload = ['type' => 'email.delivered', 'data' => ['email_id' => 're_none']];
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $ts = (string) time();
    $validSig = base64_encode(hash_hmac('sha256', "msg_multi.{$ts}.{$body}", $rawSecret, true));

    postResendWebhook(
        $this,
        $payload,
        $rawSecret,
        timestamp: (int) $ts,
        signatureHeaderOverride: "v1,old_rotated_sig v1,{$validSig}",
        svixId: 'msg_multi',
    )->assertOk();
});

it('handles permanent bounce, temporary bounce, complaint, unknown events, repeat delivery, and email recovery', function () {
    $rawSecret = 'resend-secret-bytes-for-testing-456';
    config()->set('services.resend.webhook_secret', 'whsec_'.base64_encode($rawSecret));

    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(['timezone' => 'UTC']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    $client = Client::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'name' => 'Bounced Client',
        'email' => 'bad@example.test',
    ]);

    $log = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_soon',
        'client_id' => $client->id,
        'recipient_email' => 'bad@example.test',
        'dedupe_key' => 'k1',
        'provider_message_id' => 're_hard_bounce_1',
        'status' => 'sent',
    ]);

    $tempLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_due_today',
        'client_id' => $client->id,
        'recipient_email' => 'bad@example.test',
        'dedupe_key' => 'k2',
        'provider_message_id' => 're_temp_bounce_1',
        'status' => 'sent',
    ]);

    $complaintLog = EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $workspace->id,
        'type' => 'client_overdue',
        'client_id' => $client->id,
        'recipient_email' => 'bad@example.test',
        'dedupe_key' => 'k3',
        'provider_message_id' => 're_complaint_1',
        'status' => 'sent',
    ]);

    // 1. Temporary / Transient bounce is ignored
    postResendWebhook($this, [
        'type' => 'email.bounced',
        'data' => [
            'email_id' => 're_temp_bounce_1',
            'to' => ['bad@example.test'],
            'bounce' => ['type' => 'Transient', 'message' => 'Mailbox full'],
        ],
    ], $rawSecret)->assertOk();
    expect($tempLog->fresh()->status)->toBe('sent')
        ->and($client->fresh()->email_bounced_at)->toBeNull();

    // 2. Permanent bounce updates log, sets email_bounced_at, logs activity
    postResendWebhook($this, [
        'type' => 'email.bounced',
        'data' => [
            'email_id' => 're_hard_bounce_1',
            'to' => ['bad@example.test'],
            'bounce' => ['type' => 'Permanent', 'message' => 'Address does not exist'],
        ],
    ], $rawSecret)->assertOk();

    expect($log->fresh()->status)->toBe('bounced')
        ->and($log->fresh()->failure_reason)->toBe('Address does not exist')
        ->and($client->fresh()->email_bounced_at)->not->toBeNull();

    $bounceActivities = Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('event', 'client.email_bounced')
        ->count();
    expect($bounceActivities)->toBe(1);

    // 3. Repeat delivery is idempotent (no duplicate activity)
    postResendWebhook($this, [
        'type' => 'email.bounced',
        'data' => [
            'email_id' => 're_hard_bounce_1',
            'to' => ['bad@example.test'],
            'bounce' => ['type' => 'Permanent', 'message' => 'Address does not exist'],
        ],
    ], $rawSecret)->assertOk();
    expect(Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('event', 'client.email_bounced')
        ->count())->toBe(1);

    // 4. Unknown events & unknown email_id are ignored cleanly
    postResendWebhook($this, ['type' => 'email.opened', 'data' => ['email_id' => 're_hard_bounce_1']], $rawSecret)->assertOk();
    postResendWebhook($this, ['type' => 'email.bounced', 'data' => ['email_id' => 're_unknown_id', 'bounce' => ['type' => 'Permanent']]], $rawSecret)->assertOk();

    // 5. Spam complaint updates log status to complained
    postResendWebhook($this, [
        'type' => 'email.complained',
        'data' => ['email_id' => 're_complaint_1', 'to' => ['bad@example.test']],
    ], $rawSecret)->assertOk();
    expect($complaintLog->fresh()->status)->toBe('complained');

    // 6. Client email change clears email_bounced_at (when changed, not when unchanged)
    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);
    Livewire::test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('email', 'bad@example.test')
        ->call('saveClient')
        ->assertHasNoErrors();
    expect($client->fresh()->email_bounced_at)->not->toBeNull();

    Livewire::test('pages::clients.index')
        ->call('editClient', $client->id)
        ->set('email', 'fixed@example.test')
        ->call('saveClient')
        ->assertHasNoErrors();
    expect($client->fresh()->email_bounced_at)->toBeNull();
});
