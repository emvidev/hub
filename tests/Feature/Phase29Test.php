<?php

use App\Enums\UserType;
use App\Listeners\RecordMailSendCount;
use App\Mail\ResendLimitWarningMail;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\MailSendCount;
use App\Models\PlanPayment;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\UsageStatsCollector;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

function createPhase29Admin(): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'two_factor_secret' => encrypt('SECRET123456'),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->forceFill(['type' => UserType::AppOwner])->save();

    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return $user;
}

it('restricts /admin and sidebar Admin section to verified 2FA app owners and preserves /admin/feedback', function (): void {
    $admin = createPhase29Admin();

    $nonOwner = User::factory()->create([
        'email_verified_at' => now(),
        'two_factor_secret' => encrypt('SECRET'),
        'two_factor_confirmed_at' => now(),
    ]);
    $ws = Workspace::factory()->create();
    $ws->users()->attach($nonOwner->id, ['role' => 'owner']);

    $no2faOwner = User::factory()->create([
        'email_verified_at' => now(),
        'two_factor_secret' => null,
        'two_factor_confirmed_at' => null,
    ]);
    $no2faOwner->forceFill(['type' => UserType::AppOwner])->save();
    $ws2 = Workspace::factory()->create();
    $ws2->users()->attach($no2faOwner->id, ['role' => 'owner']);

    // Guest -> login
    $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

    // Non-owner -> 404 + no Admin nav
    $this->actingAs($nonOwner);
    app(CurrentWorkspace::class)->set($ws);
    $this->get(route('admin.dashboard'))->assertNotFound();
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Admin Dashboard');

    // App owner without 2FA -> 404
    $this->actingAs($no2faOwner);
    app(CurrentWorkspace::class)->set($ws2);
    $this->get(route('admin.dashboard'))->assertNotFound();

    // Valid app owner -> 200 on /admin and /admin/feedback + Admin sidebar visible
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($admin->workspaces()->first());

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Does Hub pay for itself?')
        ->assertSee('Admin');

    $this->get(route('admin.feedback'))->assertOk();
});

it('increments today UTC mail_send_counts on MessageSent and does not throw on failure', function (): void {
    $todayUtc = CarbonImmutable::now('UTC')->toDateString();

    $email = (new Email)
        ->from('hello@hub.test')
        ->to('client@example.test')
        ->subject('Test')
        ->text('Body');
    $symfonySent = new SymfonySentMessage($email, new Envelope(new Address('hello@hub.test'), [new Address('client@example.test')]));
    $sentMessage = new SentMessage($symfonySent);

    event(new MessageSent($sentMessage));
    event(new MessageSent($sentMessage));

    expect(MailSendCount::query()->where('date', $todayUtc)->value('sent'))->toBe(2);

    // Simulate DB failure inside listener: must catch & not throw
    DB::shouldReceive('table')->with('mail_send_counts')->andThrow(new RuntimeException('DB down'));
    (new RecordMailSendCount)->handle(new MessageSent($sentMessage));
    DB::clearResolvedInstances();
});

it('computes self-funding MRR, email limits/colors/projection, upgrade candidates, and expiring Pro correctly', function (): void {
    Cache::flush();
    config()->set('hub.resend_plan.daily_limit', 100);
    config()->set('hub.resend_plan.monthly_limit', 3000);
    config()->set('hub.resend_plan.upgrade_cost_idr', 330000);

    $collector = app(UsageStatsCollector::class);

    // 0 Pro -> 3 needed (against default 297.000 running costs)
    $stats0 = $collector->collectAdminDashboard(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    expect($stats0['self_funding']['mrr_idr'])->toBe(0)
        ->and($stats0['self_funding']['subscribers_needed'])->toBe(3)
        ->and($stats0['self_funding']['break_even_covered'])->toBeFalse();

    // 2 Pro -> 198.000, 2 needed
    $owner1 = User::factory()->create();
    $pro1 = Workspace::factory()->create(['name' => 'Pro One']);
    $pro1->users()->attach($owner1->id, ['role' => 'owner']);
    $pro1->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::parse('2026-12-14 00:00:00', 'UTC')])->save();

    $owner2 = User::factory()->create();
    $pro2 = Workspace::factory()->create(['name' => 'Pro Two']);
    $pro2->users()->attach($owner2->id, ['role' => 'owner']);
    $pro2->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::parse('2027-02-01 00:00:00', 'UTC')])->save();

    // Revenue only counts paid in this month
    PlanPayment::create([
        'workspace_id' => $pro1->id,
        'workspace_name' => $pro1->name,
        'order_number' => 'P29-PAID-THIS',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => CarbonImmutable::parse('2026-12-10 01:00:00', 'UTC'),
        'paid_at' => CarbonImmutable::parse('2026-12-05 05:00:00', 'UTC'),
    ]);
    PlanPayment::create([
        'workspace_id' => $pro1->id,
        'workspace_name' => $pro1->name,
        'order_number' => 'P29-PEND-THIS',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PENDING,
        'expires_at' => CarbonImmutable::parse('2026-12-10 01:00:00', 'UTC'),
    ]);
    PlanPayment::create([
        'workspace_id' => $pro1->id,
        'workspace_name' => $pro1->name,
        'order_number' => 'P29-PAID-LAST',
        'months' => 1,
        'amount_idr' => 99000,
        'status' => PlanPayment::STATUS_PAID,
        'expires_at' => CarbonImmutable::parse('2026-11-10 01:00:00', 'UTC'),
        'paid_at' => CarbonImmutable::parse('2026-11-10 01:00:00', 'UTC'),
    ]);

    $stats2 = $collector->collectAdminDashboard(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    expect($stats2['self_funding']['mrr_idr'])->toBe(198000)
        ->and($stats2['self_funding']['subscribers_needed'])->toBe(1)
        ->and($stats2['self_funding']['pro_revenue_this_month_idr'])->toBe(99000)
        ->and($stats2['self_funding']['pro_revenue_last_month_idr'])->toBe(99000)
        ->and($stats2['pro']['expiring_soon'])->toHaveCount(1)
        ->and($stats2['pro']['expiring_soon'][0]['workspace_name'])->toBe('Pro One');

    // 4 Pro -> covered
    foreach (['Pro Three', 'Pro Four'] as $name) {
        $ws = Workspace::factory()->create(['name' => $name]);
        $ws->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::parse('2027-02-01 00:00:00', 'UTC')])->save();
    }

    // Upgrade candidate: Free workspace with 8/10 invoices this month; Pro workspace with 9/10 must NOT appear
    $freeCandidateOwner = User::factory()->create(['email' => 'candidate@example.test']);
    $freeCandidate = Workspace::factory()->create(['name' => 'Near Limit Studio']);
    $freeCandidate->users()->attach($freeCandidateOwner->id, ['role' => 'owner']);

    $client = Client::factory()->create(['workspace_id' => $freeCandidate->id]);
    $purchase = Purchase::factory()->create([
        'workspace_id' => $freeCandidate->id,
        'client_id' => $client->id,
        'created_by' => $freeCandidateOwner->id,
    ]);
    $charge = Charge::factory()->create([
        'workspace_id' => $freeCandidate->id,
        'purchase_id' => $purchase->id,
    ]);
    for ($i = 1; $i <= 8; $i++) {
        Invoice::factory()->create([
            'workspace_id' => $freeCandidate->id,
            'charge_id' => $charge->id,
            'number' => "NL-2026-000{$i}",
            'issued_on' => '2026-12-05',
        ]);
    }

    // Pro workspace with 9 invoices -> never listed as candidate
    $proClient = Client::factory()->create(['workspace_id' => $pro2->id]);
    $proPurchase = Purchase::factory()->create([
        'workspace_id' => $pro2->id,
        'client_id' => $proClient->id,
        'created_by' => $owner2->id,
    ]);
    $proCharge = Charge::factory()->create([
        'workspace_id' => $pro2->id,
        'purchase_id' => $proPurchase->id,
    ]);
    for ($i = 1; $i <= 9; $i++) {
        Invoice::factory()->create([
            'workspace_id' => $pro2->id,
            'charge_id' => $proCharge->id,
            'number' => "PRO-2026-000{$i}",
            'issued_on' => '2026-12-05',
        ]);
    }

    // Email counts & projection: 86 today (red >85%), 700 across 10 days -> projected 2170 (amber 60-85%)
    MailSendCount::create(['date' => '2026-12-10', 'sent' => 86]);
    MailSendCount::create(['date' => '2026-12-09', 'sent' => 614]);

    $stats4 = $collector->collectAdminDashboard(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
    expect($stats4['self_funding']['break_even_covered'])->toBeTrue()
        ->and($stats4['self_funding']['mrr_idr'])->toBe(396000)
        ->and($stats4['email']['today_sent'])->toBe(86)
        ->and($stats4['email']['month_sent'])->toBe(700)
        ->and($stats4['email']['month_projected'])->toBe(2170)
        ->and($stats4['upgrade_candidates'])->toHaveCount(1)
        ->and($stats4['upgrade_candidates'][0]['workspace_name'])->toBe('Near Limit Studio')
        ->and($stats4['upgrade_candidates'][0]['used'])->toBe(8);

    // Render /admin to verify threshold bar colors (red for today >85%, amber for projected 72%)
    $admin = createPhase29Admin();
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($admin->workspaces()->first());
    Cache::put('admin:dashboard:stats', $stats4, now()->addMinutes(5));

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Hub pays for itself: +IDR 99.000 / month')
        ->assertSee('bg-red-500')
        ->assertSee('bg-amber-500')
        ->assertSee('Near Limit Studio');
});

it('sends early warning email once at 80% daily limit and avoids self-triggering loop', function (): void {
    Mail::fake();
    Cache::flush();
    config()->set('hub.admin_email', 'founder@hub.test');
    config()->set('hub.resend_plan.daily_limit', 100);
    config()->set('hub.resend_plan.monthly_limit', 3000);

    $todayUtc = CarbonImmutable::now('UTC')->toDateString();
    MailSendCount::create(['date' => $todayUtc, 'sent' => 79]);

    $normalEmail = (new Email)->from('hello@hub.test')->to('c@example.test')->subject('Hi')->text('Hi');
    $normalEvent = new MessageSent(new SentMessage(new SymfonySentMessage($normalEmail, new Envelope(new Address('hello@hub.test'), [new Address('c@example.test')]))));

    // Hits 80 -> sends daily warning once
    (new RecordMailSendCount)->handle($normalEvent);
    Mail::assertSent(ResendLimitWarningMail::class, 1);

    // Hits 81 -> not repeated same day
    (new RecordMailSendCount)->handle($normalEvent);
    Mail::assertSent(ResendLimitWarningMail::class, 1);

    // Warning email header prevents re-triggering
    $warningEmail = (new Email)->from('hello@hub.test')->to('founder@hub.test')->subject('Warn')->text('Warn');
    $warningEmail->getHeaders()->addTextHeader('X-Hub-Resend-Warning', '1');
    $warningEvent = new MessageSent(new SentMessage(new SymfonySentMessage($warningEmail, new Envelope(new Address('hello@hub.test'), [new Address('founder@hub.test')]))));
    (new RecordMailSendCount)->handle($warningEvent);
    Mail::assertSent(ResendLimitWarningMail::class, 1);
});
