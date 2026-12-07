<?php

use App\Enums\UserType;
use App\Models\Activity;
use App\Models\AdminAction;
use App\Models\Client;
use App\Models\EmailLog;
use App\Models\PlanPayment;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * @return array{0: User, 1: Workspace}
 */
function createPhase36Admin(): array
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'two_factor_secret' => encrypt('SECRET123456'),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->forceFill(['type' => UserType::AppOwner])->save();

    $workspace = Workspace::factory()->create(['name' => 'Admin Home']);
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('gates all Phase 36 admin pages by the admin gate across production and local', function (): void {
    [$admin, $adminWs] = createPhase36Admin();
    $nonAdmin = User::factory()->create(['email_verified_at' => now()]);
    $nonAdminWs = Workspace::factory()->create();
    $nonAdminWs->users()->attach($nonAdmin->id, ['role' => 'owner']);

    $routes = ['admin.subscribers', 'admin.users', 'admin.payments', 'admin.emails', 'admin.log'];

    // Non-admin -> 404
    $this->actingAs($nonAdmin);
    app(CurrentWorkspace::class)->set($nonAdminWs);
    foreach ($routes as $name) {
        $this->get(route($name))->assertNotFound();
    }

    // Admin with 2FA -> 200
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);
    foreach ($routes as $name) {
        $this->get(route($name))->assertOk();
    }

    // Local without 2FA -> 200
    $no2faAdmin = User::factory()->create(['email_verified_at' => now()]);
    $no2faAdmin->forceFill(['type' => UserType::AppOwner])->save();
    $originalEnv = $this->app['env'];
    try {
        $this->app['env'] = 'local';
        $this->actingAs($no2faAdmin);
        app(CurrentWorkspace::class)->set($adminWs);
        foreach ($routes as $name) {
            $this->get(route($name))->assertOk();
        }
    } finally {
        $this->app['env'] = $originalEnv;
    }
});

it('displays subscribers with status, paid-so-far, source, filters, and search', function (): void {
    [$admin, $adminWs] = createPhase36Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    // Active Pro with DOKU payments
    $o1 = User::factory()->create(['email' => 'doku-owner@example.test']);
    $activeDoku = Workspace::factory()->create(['name' => 'Doku Studio']);
    $activeDoku->users()->attach($o1->id, ['role' => 'owner']);
    $activeDoku->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::now('UTC')->addDays(20)])->save();
    PlanPayment::create([
        'workspace_id' => $activeDoku->id,
        'workspace_name' => $activeDoku->name,
        'order_number' => 'P36-SUB-1',
        'months' => 3,
        'amount_idr' => 297000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => now(),
        'paid_at' => now()->subDays(5),
    ]);

    // Ending soon manual Pro
    $o2 = User::factory()->create(['email' => 'manual-owner@example.test']);
    $endingSoon = Workspace::factory()->create(['name' => 'Manual Studio']);
    $endingSoon->users()->attach($o2->id, ['role' => 'owner']);
    $endingSoon->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::now('UTC')->addDays(4)])->save();

    // Expired Pro within 90 days
    $o3 = User::factory()->create(['email' => 'expired-owner@example.test']);
    $expired = Workspace::factory()->create(['name' => 'Expired Studio']);
    $expired->users()->attach($o3->id, ['role' => 'owner']);
    $expired->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::now('UTC')->subDays(10)])->save();

    // Default filter (active): sees Doku Studio & Manual Studio, not Expired Studio
    Livewire::test('pages::admin.subscribers')
        ->assertSee('Doku Studio')
        ->assertSee('IDR 297.000 (3m)')
        ->assertSee('DOKU')
        ->assertSee('Manual Studio')
        ->assertSee('Manual')
        ->assertSee('Ending soon')
        ->assertDontSee('Expired Studio')
        ->set('statusFilter', 'expired')
        ->assertSee('Expired Studio')
        ->assertDontSee('Doku Studio')
        ->set('statusFilter', 'all')
        ->set('search', 'manual-owner@example.test')
        ->assertSee('Manual Studio')
        ->assertDontSee('Doku Studio');
});

it('displays users with sign-in methods, 2FA, last seen, and never exposes client business data', function (): void {
    [$admin, $adminWs] = createPhase36Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    $user = User::factory()->create([
        'name' => 'Avery Builder',
        'email' => 'avery@studio.test',
        'password' => Hash::make('secret-pass-123'),
        'email_verified_at' => now(),
        'two_factor_secret' => encrypt('SEC'),
        'two_factor_confirmed_at' => now(),
    ]);
    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'g-123',
    ]);
    $ws = Workspace::factory()->create(['name' => 'Avery Co']);
    $ws->users()->attach($user->id, ['role' => 'owner']);

    // Client business data that MUST NOT appear anywhere in Users response
    Client::factory()->create([
        'workspace_id' => $ws->id,
        'name' => 'Confidential Client Corp',
        'email' => 'secret-client@private.test',
    ]);

    $lastSeenTs = CarbonImmutable::parse('2026-12-06 10:00:00', 'UTC')->timestamp;
    DB::table('sessions')->insert([
        'id' => 'sess-p36-1',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Test',
        'payload' => 'a',
        'last_activity' => $lastSeenTs,
    ]);

    Livewire::test('pages::admin.users')
        ->set('search', 'avery@studio.test')
        ->assertSee('Avery Builder')
        ->assertSee('Password, Google')
        ->assertSee('Dec 6, 2026 17:00')
        ->assertDontSee('Confidential Client Corp')
        ->assertDontSee('secret-client@private.test');
});

it('applies SetWorkspacePlan actions with required note, logs admin_actions and workspace activity, and ends Pro on Set to Free', function (): void {
    [$admin, $adminWs] = createPhase36Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    $ws = Workspace::factory()->create(['name' => 'Target Studio']);
    $ws->forceFill([
        'plan' => 'pro',
        'plan_expires_at' => CarbonImmutable::parse('2026-01-31 10:00:00', 'UTC'),
    ])->save();

    $this->travelTo(CarbonImmutable::parse('2026-01-15 10:00:00', 'UTC'));

    // Note is required
    Livewire::test('pages::admin.plan-actions', ['workspaceId' => $ws->id])
        ->set('months', 1)
        ->set('note', '')
        ->call('openExtendConfirm')
        ->assertHasErrors(['note'])
        ->set('note', 'DOKU paid but stuck')
        ->call('openExtendConfirm')
        ->assertSet('showConfirmModal', true)
        ->call('applyPlanAction')
        ->assertHasNoErrors();

    $ws->refresh();
    expect($ws->plan_expires_at?->toDateString())->toBe('2026-02-28');

    expect(AdminAction::query()->where('action', 'plan.extended')->where('note', 'DOKU paid but stuck')->exists())->toBeTrue();
    expect(Activity::withoutGlobalScope('workspace')->where('workspace_id', $ws->id)->where('event', 'plan.changed_by_support')->exists())->toBeTrue();

    // Set to Free ends Pro immediately
    Livewire::test('pages::admin.plan-actions', ['workspaceId' => $ws->id])
        ->set('note', 'Refund issued')
        ->call('openFreeConfirm')
        ->call('applyPlanAction')
        ->assertHasNoErrors();

    expect($ws->fresh()?->effectivePlan())->toBe('free');
    expect(AdminAction::query()->where('action', 'plan.set_free')->where('note', 'Refund issued')->exists())->toBeTrue();

    // Admin log lists both actions
    $this->get(route('admin.log'))
        ->assertOk()
        ->assertSee('plan.extended')
        ->assertSee('DOKU paid but stuck')
        ->assertSee('plan.set_free')
        ->assertSee('Refund issued');

    $this->travelBack();
});

it('checks pending payments with DOKU now, handles success, pending, failed, and enforces 10s throttle', function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config()->set('services.doku.mode', 'sandbox');
    config()->set('services.doku.client_id', 'BRN-TEST');
    config()->set('services.doku.secret_key', 'SK-TEST');
    config()->set('services.doku.base_url', 'https://api-sandbox.doku.com');

    [$admin, $adminWs] = createPhase36Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    $ws = Workspace::factory()->create(['name' => 'Pay Studio']);
    $pSuccess = PlanPayment::create([
        'workspace_id' => $ws->id,
        'workspace_name' => $ws->name,
        'order_number' => 'P36-CHK-OK',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);
    $pSuccess->forceFill(['created_at' => now()->subMinutes(20)])->save();

    $pPending = PlanPayment::create([
        'workspace_id' => $ws->id,
        'workspace_name' => $ws->name,
        'order_number' => 'P36-CHK-PEND',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);
    $pPending->forceFill(['created_at' => now()->subMinutes(20)])->save();

    $pFailed = PlanPayment::create([
        'workspace_id' => $ws->id,
        'workspace_name' => $ws->name,
        'order_number' => 'P36-CHK-FAIL',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => now()->addHour(),
    ]);
    $pFailed->forceFill(['created_at' => now()->subMinutes(20)])->save();

    Http::fake([
        'https://api-sandbox.doku.com/orders/v1/status/P36-CHK-OK' => Http::response([
            'order' => ['amount' => 99000],
            'transaction' => ['status' => 'SUCCESS'],
            'channel' => ['id' => 'QRIS'],
        ], 200),
        'https://api-sandbox.doku.com/orders/v1/status/P36-CHK-PEND' => Http::response([
            'order' => ['amount' => 99000],
            'transaction' => ['status' => 'PENDING'],
        ], 200),
        'https://api-sandbox.doku.com/orders/v1/status/P36-CHK-FAIL' => Http::response([
            'order' => ['amount' => 99000],
            'transaction' => ['status' => 'FAILED'],
        ], 200),
    ]);

    Livewire::test('pages::admin.payments')
        ->call('checkWithDoku', $pSuccess->id)
        ->assertSee('Paid, Pro activated until')
        ->call('checkWithDoku', $pPending->id)
        ->assertSee('Still pending at DOKU')
        // Immediate second click on same pending payment is throttled
        ->call('checkWithDoku', $pPending->id)
        ->assertSee('Please wait')
        ->call('checkWithDoku', $pFailed->id)
        ->assertSee('Failed');

    expect($pSuccess->fresh()?->status)->toBe(PlanPayment::STATUS_PAID)
        ->and($ws->fresh()?->effectivePlan())->toBe('pro')
        ->and($pFailed->fresh()?->status)->toBe(PlanPayment::STATUS_FAILED)
        ->and(AdminAction::query()->where('action', 'payment.checked')->count())->toBe(3);
});

it('masks recipient addresses on Emails page and lists only failed and bounced rows', function (): void {
    [$admin, $adminWs] = createPhase36Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    $ws = Workspace::factory()->create(['name' => 'Mail Studio']);

    EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $ws->id,
        'type' => 'digest',
        'dedupe_key' => 'p36-sent',
        'recipient_email' => 'ok-user@gmail.com',
        'status' => 'sent',
    ]);
    EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $ws->id,
        'type' => 'client_overdue',
        'dedupe_key' => 'p36-failed',
        'recipient_email' => 'alice@gmail.com',
        'status' => 'failed',
        'error_message' => 'SMTP timeout',
    ]);
    EmailLog::withoutGlobalScope('workspace')->create([
        'workspace_id' => $ws->id,
        'type' => 'hub_invoice',
        'dedupe_key' => 'p36-bounced',
        'recipient_email' => 'bob@yahoo.com',
        'status' => 'bounced',
        'error_message' => 'Mailbox unavailable',
    ]);

    Livewire::test('pages::admin.emails')
        ->assertSee('a•••@gmail.com')
        ->assertSee('b•••@yahoo.com')
        ->assertDontSee('alice@gmail.com')
        ->assertDontSee('bob@yahoo.com')
        ->assertDontSee('o•••@gmail.com')
        ->set('search', 'alice@gmail.com')
        ->assertSee('a•••@gmail.com')
        ->assertDontSee('b•••@yahoo.com');
});
