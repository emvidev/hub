<?php

use App\Enums\UserType;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;

/**
 * @return array{0: User, 1: Workspace}
 */
function createPhase31User(bool $appOwner = false, bool $twoFactor = false): array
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

it('allows app owner without 2FA in local environment and requires 2FA in production while blocking non-owners everywhere', function (): void {
    Cache::flush();

    [$no2faOwner, $ownerWs] = createPhase31User(appOwner: true, twoFactor: false);
    [$regular, $regularWs] = createPhase31User(appOwner: false, twoFactor: true);

    $originalEnv = $this->app['env'];

    try {
        // Local: app owner without 2FA can open /admin and does not see 2FA hint
        $this->app['env'] = 'local';
        $this->actingAs($no2faOwner);
        app(CurrentWorkspace::class)->set($ownerWs);

        expect($no2faOwner->canUseAdmin())->toBeTrue();
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Turn on two-factor login to open Admin');

        // Local: non-owner still gets 404
        $this->actingAs($regular);
        app(CurrentWorkspace::class)->set($regularWs);
        $this->get(route('admin.dashboard'))->assertNotFound();

        // Production: app owner without 2FA gets 404
        $this->app['env'] = 'production';
        $this->actingAs($no2faOwner);
        app(CurrentWorkspace::class)->set($ownerWs);

        expect($no2faOwner->canUseAdmin())->toBeFalse();
        $this->get(route('admin.dashboard'))->assertNotFound();
    } finally {
        $this->app['env'] = $originalEnv;
    }
});

it('renders the Workspace / Admin switch, hides workspace nav in admin mode, shows dimmed segment without 2FA, and hides switch for regular users', function (): void {
    Cache::flush();

    [$admin, $adminWs] = createPhase31User(appOwner: true, twoFactor: true);
    $this->actingAs($admin);
    app(CurrentWorkspace::class)->set($adminWs);

    // Workspace mode (/dashboard): switch present, Workspace active, old App owner panel gone
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Workspace or Admin mode')
        ->assertSee('Purchases')
        ->assertDontSee('App owner');

    // Admin mode (/admin): Admin active, workspace desktop nav items absent, admin nav items present
    $adminResponse = $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Workspace or Admin mode')
        ->assertSee('Dashboard')
        ->assertSee('Feedback')
        ->assertDontSee('App owner');

    $html = $adminResponse->getContent();
    expect($html)->toBeString();
    preg_match('/<aside[^>]*>.*?<\/aside>/s', (string) $html, $asideMatch);
    $desktopSidebar = $asideMatch[0] ?? '';
    expect($desktopSidebar)->not->toBe('')
        ->and($desktopSidebar)->not->toContain(route('purchases.index'))
        ->and($desktopSidebar)->not->toContain(route('clients.index'))
        ->and($desktopSidebar)->not->toContain(route('catalog.index'));

    // App owner without 2FA in production -> dimmed Admin segment + 2FA hint
    $originalEnv = $this->app['env'];
    try {
        $this->app['env'] = 'production';
        [$no2faOwner, $no2faWs] = createPhase31User(appOwner: true, twoFactor: false);
        $this->actingAs($no2faOwner);
        app(CurrentWorkspace::class)->set($no2faWs);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Workspace or Admin mode')
            ->assertSee('data-admin-dimmed', false)
            ->assertSee('Turn on two-factor login to open Admin');
    } finally {
        $this->app['env'] = $originalEnv;
    }

    // Regular user -> no switch
    [$regular, $regularWs] = createPhase31User(appOwner: false, twoFactor: true);
    $this->actingAs($regular);
    app(CurrentWorkspace::class)->set($regularWs);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Workspace or Admin mode');
});
