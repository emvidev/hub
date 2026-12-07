<?php

use App\Actions\SendSetPasswordLink;
use App\Mail\PasswordAddedNoticeMail;
use App\Mail\SetPasswordLinkMail;
use App\Models\Activity;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

/**
 * @return array{0: User, 1: Workspace}
 */
function createPhase33User(bool $hasPassword = false): array
{
    $user = User::factory()->create([
        'password' => $hasPassword ? Hash::make('existing-password-123') : null,
        'email_verified_at' => now(),
    ]);
    $workspace = Workspace::factory()->create();
    $workspace->users()->attach($user->id, ['role' => 'owner']);

    return [$user, $workspace];
}

it('sends dedicated SetPasswordLinkMail and allows a logged-in passwordless user to set a password', function (): void {
    Mail::fake();
    [$user, $workspace] = createPhase33User(hasPassword: false);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($workspace);

    $result = app(SendSetPasswordLink::class)->handle($user);
    expect($result['ok'])->toBeTrue();

    $sentUrl = null;
    Mail::assertSent(SetPasswordLinkMail::class, function (SetPasswordLinkMail $mail) use ($user, &$sentUrl): bool {
        $sentUrl = $mail->url;

        return $mail->hasTo($user->email);
    });

    expect($sentUrl)->not->toBeNull()
        ->and($sentUrl)->toContain('/settings/set-password/');

    // Visiting the link while logged in opens the form (not redirected to dashboard)
    $this->get((string) $sentUrl)
        ->assertOk()
        ->assertSee('Set your Hub password')
        ->assertSee('New password');

    $token = basename((string) parse_url((string) $sentUrl, PHP_URL_PATH));

    // Submitting the form sets the password, keeps user logged in, deletes token, logs activity, sends notice email
    Livewire::test('pages::settings.set-password', ['token' => $token])
        ->set('password', 'brand-new-secret-pass-123')
        ->set('password_confirmation', 'brand-new-secret-pass-123')
        ->call('setPassword')
        ->assertRedirect(route('security.edit'));

    $freshUser = $user->fresh();
    expect($freshUser)->not->toBeNull()
        ->and(Hash::check('brand-new-secret-pass-123', (string) $freshUser?->password))->toBeTrue()
        ->and(auth()->id())->toBe($user->id)
        ->and(Password::broker()->tokenExists($freshUser, $token))->toBeFalse();

    expect(Activity::withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('event', 'user.password_set')
        ->exists())->toBeTrue();

    Mail::assertSent(PasswordAddedNoticeMail::class, fn (PasswordAddedNoticeMail $mail): bool => $mail->hasTo($user->email));
});

it('shows expired message for wrong, expired, or another users token', function (): void {
    [$userA, $wsA] = createPhase33User(hasPassword: false);
    [$userB] = createPhase33User(hasPassword: false);

    $tokenForB = Password::broker()->createToken($userB);

    $this->actingAs($userA);
    app(CurrentWorkspace::class)->set($wsA);

    // Wrong token
    $this->get(route('password.set', ['token' => 'not-a-real-token']))
        ->assertOk()
        ->assertSee('This link has expired. Request a new one from Settings → Security.')
        ->assertDontSee('New password');

    // Another user's token
    $this->get(route('password.set', ['token' => $tokenForB]))
        ->assertOk()
        ->assertSee('This link has expired. Request a new one from Settings → Security.')
        ->assertDontSee('New password');

    // Expired token
    $tokenForA = Password::broker()->createToken($userA);
    $this->travel(config('auth.passwords.users.expire', 60) + 5)->minutes();

    $this->get(route('password.set', ['token' => $tokenForA]))
        ->assertOk()
        ->assertSee('This link has expired. Request a new one from Settings → Security.');

    $this->travelBack();
});

it('redirects users who already have a password to Settings Security', function (): void {
    [$user, $ws] = createPhase33User(hasPassword: true);
    $token = Password::broker()->createToken($user);

    $this->actingAs($user);
    app(CurrentWorkspace::class)->set($ws);

    $this->get(route('password.set', ['token' => $token]))
        ->assertRedirect(route('security.edit'));
});

it('redirects logged-out visitors to login and returns via intended after login', function (): void {
    [$user] = createPhase33User(hasPassword: false);
    $token = Password::broker()->createToken($user);
    $targetUrl = route('password.set', ['token' => $token]);

    $this->get($targetUrl)->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe($targetUrl);
});

it('keeps Fortifys guest password reset flow working while logged out', function (): void {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $token = Password::broker()->createToken($user);

    $this->get(route('password.reset', ['token' => $token]))
        ->assertOk();

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'fortify-reset-pass-123',
        'password_confirmation' => 'fortify-reset-pass-123',
    ])->assertRedirect(route('login'));

    expect(Hash::check('fortify-reset-pass-123', (string) $user->fresh()?->password))->toBeTrue();
});
