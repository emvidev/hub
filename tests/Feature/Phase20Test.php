<?php

use App\Enums\UserType;
use App\Models\User;

it('defaults user type to customer and ignores mass assignment', function () {
    $user = User::factory()->create();

    expect($user->type)->toBe(UserType::Customer)
        ->and($user->isAppOwner())->toBeFalse();

    $user->fill(['type' => UserType::AppOwner->value])->save();

    expect($user->fresh()->type)->toBe(UserType::Customer)
        ->and($user->fresh()->isAppOwner())->toBeFalse();

    $this->post('/register', [
        'name' => 'Attacker',
        'email' => 'attacker@example.com',
        'password' => 'password123!',
        'password_confirmation' => 'password123!',
        'type' => UserType::AppOwner->value,
    ]);

    $registered = User::query()->where('email', 'attacker@example.com')->firstOrFail();

    expect($registered->type)->toBe(UserType::Customer)
        ->and($registered->isAppOwner())->toBeFalse();
});

it('promotes and revokes app owners via hub:app-owner and errors on unknown email', function () {
    $user = User::factory()->create(['email' => 'founder@emvi.test']);

    $this->artisan('hub:app-owner', ['email' => 'founder@emvi.test'])
        ->expectsOutputToContain('is now an app owner')
        ->assertExitCode(0);

    expect($user->fresh()->type)->toBe(UserType::AppOwner)
        ->and($user->fresh()->isAppOwner())->toBeTrue();

    $this->artisan('hub:app-owner', ['email' => 'founder@emvi.test', '--revoke' => true])
        ->expectsOutputToContain('is now a customer')
        ->assertExitCode(0);

    expect($user->fresh()->type)->toBe(UserType::Customer)
        ->and($user->fresh()->isAppOwner())->toBeFalse();

    $this->artisan('hub:app-owner', ['email' => 'missing@emvi.test'])
        ->expectsOutputToContain('No user found')
        ->assertExitCode(1);
});

it('restricts admin feedback page to verified app owners with 2fa regardless of HUB_ADMIN_EMAIL', function () {
    config()->set('hub.admin_email', 'inbox@emvi.test');

    $appOwner = User::factory()->appOwner()->create([
        'email' => 'founder@emvi.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);

    $appOwnerNo2fa = User::factory()->appOwner()->create([
        'email' => 'no2fa@emvi.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => null,
    ]);

    $customerWithAdminEmail = User::factory()->create([
        'email' => 'inbox@emvi.test',
        'email_verified_at' => now(),
        'two_factor_confirmed_at' => now(),
    ]);

    $this->actingAs($appOwner)->get(route('admin.feedback'))->assertOk();
    $this->actingAs($appOwnerNo2fa)->get(route('admin.feedback'))->assertNotFound();
    $this->actingAs($customerWithAdminEmail)->get(route('admin.feedback'))->assertNotFound();
});
