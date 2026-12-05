<?php

use App\Enums\UserType;
use App\Models\MailSendCount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

function createPhase30User(bool $appOwner = false, bool $twoFactor = false): array
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'two_factor_secret' => $twoFactor ? encrypt('SECRET123456') : null,
        'two_factor_confirmed_at' => $twoFactor ? now() : null,
    ]);
    if ($appOwner) {
        $user->forceFill(['type' => UserType::AppOwner])->save();
    }

    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('renders the highlighted Admin panel, App owner badge, More dot, and Admin page badges only for admins and shows 2FA hint when incomplete', function (): void {
    Cache::flush();

    // Regular user: no switch, no dot
    [$regular, $regularWs] = createPhase30User(appOwner: false, twoFactor: true);
    $this->actingAs($regular);
    app(CurrentWorkspace::class)->set($regularWs);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Workspace or Admin mode')
        ->assertDontSee('data-admin-dot', false)
        ->assertDontSee('Turn on two-factor login to open Admin');

    // App owner without 2FA: sees dimmed switch + 2FA hint, no admin links, no More dot
    [$no2faOwner, $no2faWs] = createPhase30User(appOwner: true, twoFactor: false);
    $this->actingAs($no2faOwner);
    app(CurrentWorkspace::class)->set($no2faWs);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Workspace or Admin mode')
        ->assertSee('data-admin-dimmed', false)
        ->assertSee('Turn on two-factor login to open Admin')
        ->assertDontSee('data-admin-dot', false)
        ->assertDontSee(route('admin.dashboard'));

    // Full admin: sees switch, More dot, admin links, and Admin badge on admin pages
    [$admin, $adminWs] = createPhase30User(appOwner: true, twoFactor: true);
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Workspace or Admin mode')
        ->assertSee('data-admin-dot', false)
        ->assertDontSee('Turn on two-factor login to open Admin');

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Admin dashboard')
        ->assertSee('>Admin<', false);

    $this->get(route('admin.feedback'))
        ->assertOk()
        ->assertSee('Feedback Inbox')
        ->assertSee('>Admin<', false);
});

it('renders the Does Hub pay for itself running-costs card for 0, 3, and 4 Pro workspaces and custom config', function (): void {
    Cache::flush();
    [$admin, $adminWs] = createPhase30User(appOwner: true, twoFactor: true);
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    // 0 Pro against defaults (297.000 droplet + 0 Resend) -> 3 needed, Resend line says 7
    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Does Hub pay for itself?')
        ->assertSee('Pro income IDR 0 / month · running costs IDR 297.000 · 3 more Pro subscribers to cover them')
        ->assertSee('Droplet (DigitalOcean) IDR 297.000 · Resend free · Total IDR 297.000')
        ->assertSee("Upgrading Resend would add IDR 330.000 → you'd need 7 Pro subscribers to cover everything.");

    // Add 3 Pro -> covered with +IDR 0 / month
    for ($i = 1; $i <= 3; $i++) {
        $ws = Workspace::factory()->create();
        $ws->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::now('UTC')->addMonth()])->save();
    }

    Cache::flush();
    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Hub pays for itself: +IDR 0 / month');

    // Add 4th Pro + trigger amber email bar -> +IDR 99.000 / month + close to limits warning
    $ws4 = Workspace::factory()->create();
    $ws4->forceFill(['plan' => 'pro', 'plan_expires_at' => CarbonImmutable::now('UTC')->addMonth()])->save();
    MailSendCount::create(['date' => CarbonImmutable::now('UTC')->toDateString(), 'sent' => 65]);

    Cache::flush();
    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Hub pays for itself: +IDR 99.000 / month')
        ->assertSee("Email sending is close to Resend Free's limits.");

    // Custom running costs where Resend > 0 -> Resend upgrade line hidden
    config()->set('hub.running_costs', [
        ['label' => 'Droplet (DigitalOcean)', 'idr' => 297000],
        ['label' => 'Resend', 'idr' => 330000],
    ]);

    Cache::flush();
    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Pro income IDR 396.000 / month · running costs IDR 627.000 · 3 more Pro subscribers to cover them')
        ->assertSee('Droplet (DigitalOcean) IDR 297.000 · Resend IDR 330.000 · Total IDR 627.000')
        ->assertDontSee('Upgrading Resend would add IDR');
});
