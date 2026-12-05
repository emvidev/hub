<?php

use App\Mail\ProPaymentMismatchMail;
use App\Mail\ProPaymentReceiptMail;
use App\Models\Activity;
use App\Models\PlanPayment;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\DokuSignature;
use App\Support\ActionRateLimiter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $workspaceOverrides
 * @return array{0: User, 1: Workspace}
 */
function createPhase28Owner(array $workspaceOverrides = []): array
{
    $user = User::factory()->create();
    $workspace = Workspace::factory()->create(array_merge([
        'timezone' => 'UTC',
    ], $workspaceOverrides));
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

function configureDokuCredentials(string $clientId = 'BRN-TEST-001', string $secretKey = 'SK-TEST-SECRET-KEY'): void
{
    config()->set('services.doku.mode', 'sandbox');
    config()->set('services.doku.client_id', $clientId);
    config()->set('services.doku.secret_key', $secretKey);
    config()->set('services.doku.base_url', 'https://api-sandbox.doku.com');
}

/**
 * @param  array<string, mixed>  $payload
 */
function postSignedDokuWebhook(mixed $test, array $payload, ?string $clientId = null, ?string $secretKey = null, ?string $timestamp = null, ?string $signatureOverride = null)
{
    $clientId ??= 'BRN-TEST-001';
    $secretKey ??= 'SK-TEST-SECRET-KEY';
    $requestId = 'req-'.uniqid();
    $timestamp ??= CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s\Z');
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    $signature = $signatureOverride ?? DokuSignature::sign(
        secretKey: $secretKey,
        clientId: $clientId,
        requestId: $requestId,
        requestTimestamp: $timestamp,
        requestTarget: '/webhooks/doku',
        body: $rawBody,
    );

    return $test->call(
        method: 'POST',
        uri: '/webhooks/doku',
        server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_CLIENT_ID' => $clientId,
            'HTTP_REQUEST_ID' => $requestId,
            'HTTP_REQUEST_TIMESTAMP' => $timestamp,
            'HTTP_SIGNATURE' => $signature,
        ],
        content: $rawBody,
    );
}

it('computes deterministic DOKU HMAC-SHA256 signatures matching the spec vector', function (): void {
    $body = '{"order":{"amount":99000}}';
    $expectedDigest = base64_encode(hash('sha256', $body, true));
    $expectedComponent = "Client-Id:CID-123\nRequest-Id:REQ-456\nRequest-Timestamp:2026-12-05T12:00:00Z\nRequest-Target:/checkout/v1/payment\nDigest:{$expectedDigest}";
    $expectedSig = 'HMACSHA256='.base64_encode(hash_hmac('sha256', $expectedComponent, 'SECRET-789', true));

    expect(DokuSignature::digest($body))->toBe($expectedDigest)
        ->and(DokuSignature::sign('SECRET-789', 'CID-123', 'REQ-456', '2026-12-05T12:00:00Z', '/checkout/v1/payment', $body))->toBe($expectedSig);

    // GET request omits Digest line
    $getComponent = "Client-Id:CID-123\nRequest-Id:REQ-456\nRequest-Timestamp:2026-12-05T12:00:00Z\nRequest-Target:/orders/v1/status/HUBPRO-1";
    $expectedGetSig = 'HMACSHA256='.base64_encode(hash_hmac('sha256', $getComponent, 'SECRET-789', true));

    expect(DokuSignature::sign('SECRET-789', 'CID-123', 'REQ-456', '2026-12-05T12:00:00Z', '/orders/v1/status/HUBPRO-1'))->toBe($expectedGetSig);
});

it('starts DOKU checkout, reuses pending payment, handles errors, rate-limits, blocks members, and hides button when unconfigured', function (): void {
    Http::preventStrayRequests();
    [$owner, $workspace] = createPhase28Owner();
    $member = User::factory()->create();
    $workspace->users()->attach($member->id, ['role' => 'member']);

    // Unconfigured DOKU: shows unavailable message and no pay button
    config()->set('services.doku.client_id', null);
    config()->set('services.doku.secret_key', null);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.plan')
        ->assertSee('Online payment is temporarily unavailable. Contact support@emvi.dev.')
        ->assertDontSee('Upgrade to Pro')
        ->assertDontSee('Pay with DOKU');

    // Configure DOKU and start a 3-month payment
    configureDokuCredentials();

    Http::fake([
        'https://api-sandbox.doku.com/checkout/v1/payment' => Http::sequence()
            ->push([
                'response' => [
                    'payment' => [
                        'url' => 'https://checkout-sandbox.doku.com/pay/abc123',
                    ],
                ],
            ], 200)
            ->push([], 500),
    ]);

    Livewire::test('pages::settings.plan')
        ->set('selectedMonths', 3)
        ->call('startPayment')
        ->assertRedirect('https://checkout-sandbox.doku.com/pay/abc123');

    $payment = PlanPayment::query()->where('workspace_id', $workspace->id)->first();
    expect($payment)->not->toBeNull()
        ->and($payment?->amount_idr)->toBe(297000)
        ->and($payment?->months)->toBe(3)
        ->and($payment?->status)->toBe(PlanPayment::STATUS_PENDING)
        ->and($payment?->workspace_name)->toBe($workspace->name)
        ->and($payment?->payer_name)->toBe($owner->name)
        ->and($payment?->payer_email)->toBe($owner->email)
        ->and($payment?->order_number)->toStartWith('HUBPRO-');

    Http::assertSent(function (HttpClientRequest $request) use ($payment): bool {
        $data = json_decode($request->body(), true);

        return $request->url() === 'https://api-sandbox.doku.com/checkout/v1/payment'
            && $request->hasHeader('Client-Id', 'BRN-TEST-001')
            && $request->hasHeader('Request-Id')
            && $request->hasHeader('Request-Timestamp')
            && str_starts_with($request->header('Signature')[0] ?? '', 'HMACSHA256=')
            && ($data['order']['amount'] ?? null) === 297000
            && ($data['order']['invoice_number'] ?? null) === $payment?->order_number
            && ($data['order']['callback_url'] ?? null) === route('settings.plan', ['payment' => $payment?->id]);
    });

    // Reuses pending unexpired payment for same months without another HTTP call
    Livewire::test('pages::settings.plan')
        ->set('selectedMonths', 3)
        ->call('startPayment')
        ->assertRedirect('https://checkout-sandbox.doku.com/pay/abc123');

    expect(PlanPayment::query()->where('workspace_id', $workspace->id)->count())->toBe(1);

    // API error on a different period marks row failed and shows error
    Livewire::test('pages::settings.plan')
        ->set('selectedMonths', 1)
        ->call('startPayment')
        ->assertHasErrors(['payment']);

    $failedPayment = PlanPayment::query()
        ->where('workspace_id', $workspace->id)
        ->where('months', 1)
        ->first();
    expect($failedPayment?->status)->toBe(PlanPayment::STATUS_FAILED);

    // Rate limit (10/hour): exhaust remaining hits (already hit 3 times above)
    for ($i = 0; $i < 7; $i++) {
        ActionRateLimiter::hitOrFail('plan-payment', $workspace->id, 10, 3600);
    }

    Livewire::test('pages::settings.plan')
        ->set('selectedMonths', 12)
        ->call('startPayment')
        ->assertHasErrors(['payment']);

    // Member cannot start a payment
    $this->actingAs($member);
    app(CurrentWorkspace::class)->set($workspace);

    Livewire::test('pages::settings.plan')
        ->call('startPayment')
        ->assertForbidden();
});

it('processes DOKU webhook notifications idempotently, rejects invalid signatures, flags mismatches, and sends receipts', function (): void {
    Mail::fake();
    configureDokuCredentials();
    config()->set('hub.admin_email', 'founder@hub.test');

    [$owner, $workspace] = createPhase28Owner();
    $admin = User::factory()->create();
    $workspace->users()->attach($admin->id, ['role' => 'admin']);

    $payment = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $admin->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-ORDER-001',
        'months' => 3,
        'amount_idr' => 297000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);

    $successPayload = [
        'order' => [
            'invoice_number' => 'HUBPRO-ORDER-001',
            'amount' => 297000,
        ],
        'transaction' => [
            'status' => 'SUCCESS',
        ],
        'channel' => [
            'id' => 'QRIS',
        ],
    ];

    // Invalid signature -> 401
    postSignedDokuWebhook($this, $successPayload, signatureOverride: 'HMACSHA256=invalid')
        ->assertStatus(401);

    // Wrong Client-Id -> 401
    postSignedDokuWebhook($this, $successPayload, clientId: 'WRONG-CLIENT')
        ->assertStatus(401);

    // Stale timestamp (>10 min) -> 401
    postSignedDokuWebhook($this, $successPayload, timestamp: CarbonImmutable::now('UTC')->subMinutes(15)->format('Y-m-d\TH:i:s\Z'))
        ->assertStatus(401);

    expect($workspace->fresh()?->effectivePlan())->toBe('free');

    // Unknown order -> 200 ignored
    postSignedDokuWebhook($this, [
        'order' => ['invoice_number' => 'UNKNOWN-999', 'amount' => 99000],
        'transaction' => ['status' => 'SUCCESS'],
    ])->assertOk();

    // Valid SUCCESS notification -> activates Pro and queues receipt (to admin, CC owner)
    $this->travelTo(CarbonImmutable::parse('2026-01-31 10:00:00', 'UTC'));

    postSignedDokuWebhook($this, $successPayload)->assertOk();

    $workspace->refresh();
    $payment->refresh();

    expect($workspace->effectivePlan())->toBe('pro')
        ->and($workspace->plan_expires_at?->toDateString())->toBe('2026-04-30')
        ->and($payment->status)->toBe(PlanPayment::STATUS_PAID)
        ->and($payment->payment_channel)->toBe('QRIS')
        ->and($payment->pro_until?->toDateString())->toBe('2026-04-30');

    expect(Activity::withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->where('event', 'plan.pro_activated')->exists())->toBeTrue();

    Mail::assertQueued(ProPaymentReceiptMail::class, 1);
    Mail::assertQueued(ProPaymentReceiptMail::class, fn (ProPaymentReceiptMail $mail): bool => $mail->hasTo($admin->email)
        && $mail->hasCc($owner->email)
        && $mail->channelLabel === 'QRIS'
        && $mail->amountFormatted === 'IDR 297.000');

    // Duplicate SUCCESS notification -> 200, no duplicate activation or receipt
    postSignedDokuWebhook($this, $successPayload)->assertOk();
    expect($workspace->fresh()?->plan_expires_at?->toDateString())->toBe('2026-04-30');
    Mail::assertQueued(ProPaymentReceiptMail::class, 1);

    // Extending an active Pro adds to existing expiry
    $extensionPayment = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-ORDER-002',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);

    postSignedDokuWebhook($this, [
        'order' => ['invoice_number' => 'HUBPRO-ORDER-002', 'amount' => 99000],
        'transaction' => ['status' => 'SUCCESS'],
        'channel' => ['id' => 'VIRTUAL_ACCOUNT_BCA'],
    ])->assertOk();

    expect($workspace->fresh()?->plan_expires_at?->toDateString())->toBe('2026-05-30');

    // Amount mismatch -> no activation, emails admin
    $mismatchPayment = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-ORDER-003',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);

    postSignedDokuWebhook($this, [
        'order' => ['invoice_number' => 'HUBPRO-ORDER-003', 'amount' => 1000],
        'transaction' => ['status' => 'SUCCESS'],
    ])->assertOk();

    expect($mismatchPayment->fresh()?->status)->toBe(PlanPayment::STATUS_PENDING);
    Mail::assertSent(ProPaymentMismatchMail::class, fn (ProPaymentMismatchMail $mail): bool => $mail->hasTo('founder@hub.test'));

    // FAILED notification marks pending payment failed
    postSignedDokuWebhook($this, [
        'order' => ['invoice_number' => 'HUBPRO-ORDER-003', 'amount' => 99000],
        'transaction' => ['status' => 'FAILED'],
    ])->assertOk();

    expect($mismatchPayment->fresh()?->status)->toBe(PlanPayment::STATUS_FAILED);

    $this->travelBack();
});

it('reconciles pending payments and expires stale ones via hub:plans:reconcile', function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    configureDokuCredentials();

    [, $ws1] = createPhase28Owner();
    [, $ws2] = createPhase28Owner();

    $paidPending = PlanPayment::create([
        'workspace_id' => $ws1->id,
        'workspace_name' => $ws1->name,
        'order_number' => 'HUBPRO-RECON-1',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addMinutes(30),
    ]);
    $paidPending->forceFill(['created_at' => now()->subMinutes(10)])->save();

    $stalePending = PlanPayment::create([
        'workspace_id' => $ws2->id,
        'workspace_name' => $ws2->name,
        'order_number' => 'HUBPRO-RECON-2',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->subMinutes(40),
    ]);
    $stalePending->forceFill(['created_at' => now()->subHours(2)])->save();

    Http::fake([
        'https://api-sandbox.doku.com/orders/v1/status/HUBPRO-RECON-1' => Http::response([
            'order' => ['amount' => 99000],
            'transaction' => ['status' => 'SUCCESS'],
            'channel' => ['id' => 'QRIS'],
        ], 200),
        'https://api-sandbox.doku.com/orders/v1/status/HUBPRO-RECON-2' => Http::response([
            'order' => ['amount' => 99000],
            'transaction' => ['status' => 'PENDING'],
        ], 200),
    ]);

    $this->artisan('hub:plans:reconcile')->assertSuccessful();

    expect($paidPending->fresh()?->status)->toBe(PlanPayment::STATUS_PAID)
        ->and($ws1->fresh()?->effectivePlan())->toBe('pro')
        ->and($stalePending->fresh()?->status)->toBe(PlanPayment::STATUS_EXPIRED)
        ->and($ws2->fresh()?->effectivePlan())->toBe('free');
});

it('shows paid, pending with polling, and failed states on return and returns 404 for foreign payments', function (): void {
    configureDokuCredentials();
    [$owner, $workspace] = createPhase28Owner();
    [, $otherWorkspace] = createPhase28Owner();

    $paid = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-RET-1',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now()->addHour(),
        'paid_at' => now(),
        'pro_until' => now()->addMonth(),
    ]);

    $pending = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-RET-2',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);

    $failed = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-RET-3',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_FAILED,
        'expires_at' => now()->addHour(),
    ]);

    $foreign = PlanPayment::create([
        'workspace_id' => $otherWorkspace->id,
        'workspace_name' => $otherWorkspace->name,
        'order_number' => 'HUBPRO-RET-4',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now()->addHour(),
    ]);

    $this->actingAs($owner);
    app(CurrentWorkspace::class)->set($workspace);

    $this->get(route('settings.plan', ['payment' => $paid->id]))
        ->assertOk()
        ->assertSee("You're on Pro until");

    $this->get(route('settings.plan', ['payment' => $pending->id]))
        ->assertOk()
        ->assertSee('Waiting for DOKU to confirm your payment')
        ->assertSee('wire:poll');

    $this->get(route('settings.plan', ['payment' => $failed->id]))
        ->assertOk()
        ->assertSee("Payment didn't go through.")
        ->assertSee('Try again');

    $this->get(route('settings.plan', ['payment' => $foreign->id]))
        ->assertNotFound();
});

it('keeps paid plan_payments with snapshot fields when a workspace is deleted', function (): void {
    [$owner, $workspace] = createPhase28Owner(['name' => 'Deleted Studio']);

    $payment = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'workspace_name' => $workspace->name,
        'payer_name' => $owner->name,
        'payer_email' => $owner->email,
        'order_number' => 'HUBPRO-KEEP-1',
        'months' => 3,
        'amount_idr' => 297000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now()->addHour(),
        'paid_at' => now(),
    ]);

    $workspace->delete();

    $kept = PlanPayment::query()->find($payment->id);
    expect($kept)->not->toBeNull()
        ->and($kept?->workspace_id)->toBeNull()
        ->and($kept?->workspace_name)->toBe('Deleted Studio')
        ->and($kept?->payer_name)->toBe($owner->name)
        ->and($kept?->payer_email)->toBe($owner->email)
        ->and($kept?->status)->toBe(PlanPayment::STATUS_PAID);
});

it('prunes plan_payments older than 10 years via hub:plans:prune-payments', function (): void {
    [, $workspace] = createPhase28Owner();

    $old = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-OLD-1',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now()->subYears(10),
    ]);
    $old->forceFill(['created_at' => now()->subYears(10)->subDay()])->save();

    $recent = PlanPayment::create([
        'workspace_id' => $workspace->id,
        'workspace_name' => $workspace->name,
        'order_number' => 'HUBPRO-NEW-1',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now()->subYears(5),
    ]);
    $recent->forceFill(['created_at' => now()->subYears(5)])->save();

    $this->artisan('hub:plans:prune-payments')->assertSuccessful();

    expect(PlanPayment::query()->find($old->id))->toBeNull()
        ->and(PlanPayment::query()->find($recent->id))->not->toBeNull();
});
