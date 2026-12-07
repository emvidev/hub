<?php

use App\Models\Feedback;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Livewire\Livewire;

function mockSocialiteUser(string $provider, array $attributes, bool $expectStateless = false): void
{
    $socialUser = new SocialiteTwoUser;
    $socialUser->id = $attributes['id'];
    $socialUser->name = $attributes['name'] ?? null;
    $socialUser->email = $attributes['email'] ?? null;
    $socialUser->user = $attributes['raw'] ?? [];

    $mock = Mockery::mock(AbstractProvider::class);
    if ($expectStateless) {
        $mock->shouldReceive('stateless')->once()->andReturnSelf();
    }
    $mock->shouldReceive('user')->once()->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with($provider)->once()->andReturn($mock);
}

test('google social auth creates verified user, links existing verified email, refuses unverified email, and logs in known user', function (): void {
    config()->set('services.google.client_id', 'g-id');
    config()->set('services.google.client_secret', 'g-secret');

    // 1. New user created verified and redirected to dashboard/onboarding
    mockSocialiteUser('google', [
        'id' => 'g-user-1',
        'name' => 'Avery Chen',
        'email' => 'avery@example.test',
        'raw' => ['email_verified' => true],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('dashboard'));

    $created = User::where('email', 'avery@example.test')->firstOrFail();
    expect($created->email_verified_at)->not->toBeNull()
        ->and($created->password)->toBeNull()
        ->and(Auth::id())->toBe($created->id);

    Auth::logout();

    // 2. Known provider_user_id logs in directly
    mockSocialiteUser('google', [
        'id' => 'g-user-1',
        'name' => 'Avery Chen',
        'email' => 'avery@example.test',
        'raw' => ['email_verified' => true],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('dashboard'));
    expect(Auth::id())->toBe($created->id);

    Auth::logout();

    // 3. Existing user with verified email gets linked
    $existing = User::factory()->create(['email' => 'existing@example.test']);
    mockSocialiteUser('google', [
        'id' => 'g-user-2',
        'name' => 'Existing User',
        'email' => 'existing@example.test',
        'raw' => ['email_verified' => true],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('dashboard'));
    expect(Auth::id())->toBe($existing->id)
        ->and($existing->socialAccounts()->where('provider', 'google')->where('provider_user_id', 'g-user-2')->exists())->toBeTrue();

    Auth::logout();

    // 4. Unverified email is refused
    mockSocialiteUser('google', [
        'id' => 'g-user-unverified',
        'name' => 'Unverified',
        'email' => 'unverified@example.test',
        'raw' => ['email_verified' => false],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
    expect(Auth::check())->toBeFalse();
});

test('apple POST callback works statelessly with no session and stores first-time name', function (): void {
    config()->set('services.apple.client_id', 'com.hub.web');
    config()->set('services.apple.client_secret', 'apple-secret');

    mockSocialiteUser('apple', [
        'id' => 'apple-sub-1',
        'name' => 'Apple First Name',
        'email' => 'apple-user@privaterelay.appleid.com',
        'raw' => ['email_verified' => 'true'],
    ], expectStateless: true);

    $this->post(route('auth.social.callback', 'apple'))
        ->assertRedirect(route('dashboard'));

    $user = User::where('email', 'apple-user@privaterelay.appleid.com')->firstOrFail();
    expect($user->name)->toBe('Apple First Name')
        ->and($user->socialAccounts()->where('provider', 'apple')->exists())->toBeTrue();
});

test('linking social login to an unverified existing user wipes password, 2fa, and sessions first', function (): void {
    config()->set('services.google.client_id', 'g-id');
    config()->set('services.google.client_secret', 'g-secret');

    $attackerUser = User::factory()->create([
        'email' => 'victim@example.test',
        'password' => 'attacker-known-password',
        'email_verified_at' => null,
        'two_factor_secret' => encrypt('ATTACKER2FA'),
        'two_factor_confirmed_at' => now(),
    ]);

    DB::table('sessions')->insert([
        'id' => 'attacker-session-1',
        'user_id' => $attackerUser->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'AttackerBrowser',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);

    mockSocialiteUser('google', [
        'id' => 'g-real-owner',
        'name' => 'Real Owner',
        'email' => 'victim@example.test',
        'raw' => ['email_verified' => true],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('dashboard'));

    $fresh = $attackerUser->fresh();
    expect($fresh->email_verified_at)->not->toBeNull()
        ->and($fresh->password)->toBeNull()
        ->and($fresh->two_factor_secret)->toBeNull()
        ->and($fresh->two_factor_confirmed_at)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $attackerUser->id)->count())->toBe(0)
        ->and(Auth::attempt(['email' => 'victim@example.test', 'password' => 'attacker-known-password']))->toBeFalse()
        ->and(Auth::id())->toBe($attackerUser->id);
});

test('social sign-in redirects 2FA-enabled user to two-factor challenge instead of logging in', function (): void {
    config()->set('services.google.client_id', 'g-id');
    config()->set('services.google.client_secret', 'g-secret');

    $user = User::factory()->create([
        'email' => '2fa@example.test',
        'two_factor_secret' => encrypt('SECRET'),
        'two_factor_confirmed_at' => now(),
    ]);
    SocialAccount::create([
        'user_id' => $user->id,
        'provider' => 'google',
        'provider_user_id' => 'g-2fa-1',
        'email' => $user->email,
    ]);

    mockSocialiteUser('google', [
        'id' => 'g-2fa-1',
        'email' => $user->email,
        'raw' => ['email_verified' => true],
    ]);

    $this->get(route('auth.social.callback', 'google'))
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);

    expect(Auth::check())->toBeFalse();
});

test('passwordless user cannot log in with empty password and sees set password prompt on confirm password', function (): void {
    $user = User::factory()->create(['password' => null]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => '',
    ])->assertSessionHasErrors('password');
    expect(Auth::attempt(['email' => $user->email, 'password' => '']))->toBeFalse()
        ->and(Auth::check())->toBeFalse();

    $this->actingAs($user)
        ->get(route('password.confirm'))
        ->assertOk()
        ->assertSee('Set a password first');
});

test('disconnecting last sign-in method is refused and disconnecting with a password succeeds', function (): void {
    $passwordless = User::factory()->create(['password' => null]);
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($passwordless->id, ['role' => 'owner']);
    SocialAccount::create([
        'user_id' => $passwordless->id,
        'provider' => 'google',
        'provider_user_id' => 'g-only',
        'email' => $passwordless->email,
    ]);

    app(CurrentWorkspace::class)->set($workspace);
    $this->actingAs($passwordless);

    Livewire::test('pages::settings.security')
        ->call('disconnectSocialAccount', 'google')
        ->assertHasErrors('social');
    expect($passwordless->socialAccounts()->count())->toBe(1);

    $withPassword = User::factory()->create(['password' => 'secret-password-123']);
    $workspace->users()->attach($withPassword->id, ['role' => 'owner']);
    SocialAccount::create([
        'user_id' => $withPassword->id,
        'provider' => 'google',
        'provider_user_id' => 'g-with-pw',
        'email' => $withPassword->email,
    ]);

    $this->actingAs($withPassword);
    Livewire::test('pages::settings.security')
        ->call('disconnectSocialAccount', 'google')
        ->assertHasNoErrors();
    expect($withPassword->socialAccounts()->count())->toBe(0);
});

test('unknown social provider returns 404 and provider buttons hide when unconfigured', function (): void {
    config()->set('services.google.client_id', null);
    config()->set('services.google.client_secret', null);
    config()->set('services.apple.client_id', null);
    config()->set('services.apple.client_secret', null);
    config()->set('services.apple.private_key', null);

    $this->get('/auth/github/redirect')->assertNotFound();
    $this->get('/auth/google/redirect')->assertNotFound();

    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('Continue with Google')
        ->assertDontSee('Continue with Apple');

    config()->set('services.google.client_id', 'g-id');
    config()->set('services.google.client_secret', 'g-secret');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Continue with Google')
        ->assertDontSee('Continue with Apple');
});

test('footer shows app version plus build from REVISION file and feedback stores both', function (): void {
    $revisionPath = base_path('REVISION');
    $hadRevision = file_exists($revisionPath);
    $previousRevision = $hadRevision ? file_get_contents($revisionPath) : null;

    file_put_contents($revisionPath, "3825e6d\n");

    try {
        $user = User::factory()->create();
        $workspace = Workspace::factory()->create();
        $workspace->users()->attach($user->id, ['role' => 'owner']);
        app(CurrentWorkspace::class)->set($workspace);

        $version = (string) config('hub.version');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee("Hub {$version} · 3825e6d");

        $this->get(route('about'))
            ->assertOk()
            ->assertSee("Hub {$version}")
            ->assertDontSee('3825e6d');

        $this->actingAs($user);
        Livewire::test('pages::feedback.submit-sheet')
            ->call('openSheet', 'bug', '/dashboard')
            ->set('title', 'Version check')
            ->set('description', 'Checking app_version.')
            ->call('submit')
            ->assertHasNoErrors();

        $feedback = Feedback::withoutGlobalScope('workspace')->latest('id')->firstOrFail();
        expect($feedback->app_version)->toBe("{$version} · 3825e6d");
    } finally {
        if ($hadRevision && is_string($previousRevision)) {
            file_put_contents($revisionPath, $previousRevision);
        } else {
            @unlink($revisionPath);
        }
    }
});
