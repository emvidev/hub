<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class SocialAuthController
{
    public static function isProviderConfigured(string $provider): bool
    {
        return match ($provider) {
            SocialAccount::PROVIDER_GOOGLE => filled(config('services.google.client_id'))
                && filled(config('services.google.client_secret')),
            SocialAccount::PROVIDER_APPLE => filled(config('services.apple.client_id'))
                && (filled(config('services.apple.client_secret')) || filled(config('services.apple.private_key'))),
            default => false,
        };
    }

    public function redirect(string $provider): mixed
    {
        $this->abortUnlessValidProvider($provider);

        return $this->driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider, ActivityLogger $activities): RedirectResponse
    {
        $this->abortUnlessValidProvider($provider);

        try {
            $socialUser = $this->driver($provider)->user();
        } catch (Throwable) {
            return redirect()->route('login')->withErrors([
                'email' => __('Could not sign in with :provider. Please try again or use your email.', ['provider' => ucfirst($provider)]),
            ]);
        }

        $providerUserId = (string) $socialUser->getId();
        $email = strtolower(trim((string) ($socialUser->getEmail() ?? '')));
        $name = trim((string) ($socialUser->getName() ?? ''));
        $isEmailVerified = $this->hasVerifiedProviderEmail($socialUser);

        if (Auth::check()) {
            return $this->linkToAuthenticatedUser($provider, $providerUserId, $email, $activities);
        }

        $existingAccount = SocialAccount::query()
            ->with('user')
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($existingAccount !== null) {
            $user = $existingAccount->user;

            if ($name !== '' && $user->name === '') {
                $user->forceFill(['name' => $name])->save();
            }

            return $this->completeLogin($request, $user);
        }

        if ($email === '' || ! $isEmailVerified) {
            return redirect()->route('login')->withErrors([
                'email' => __('We could not verify your email with :provider. Please sign in or register with your email instead.', ['provider' => ucfirst($provider)]),
            ]);
        }

        $user = DB::transaction(function () use ($provider, $providerUserId, $email, $name, $activities): User {
            $existingUser = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

            if ($existingUser !== null) {
                if ($existingUser->email_verified_at === null) {
                    $existingUser->forceFill([
                        'password' => null,
                        'two_factor_secret' => null,
                        'two_factor_recovery_codes' => null,
                        'two_factor_confirmed_at' => null,
                        'remember_token' => Str::random(60),
                        'email_verified_at' => now(),
                    ])->save();

                    $existingUser->passkeys()->delete();
                    $existingUser->socialAccounts()->where('provider', '!=', $provider)->delete();
                    DB::table('sessions')->where('user_id', $existingUser->id)->delete();
                }

                SocialAccount::query()->create([
                    'user_id' => $existingUser->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerUserId,
                    'email' => $email,
                ]);

                $this->logSocialEvent($existingUser, 'user.social_linked', $provider, $activities);

                return $existingUser;
            }

            $displayName = $name !== '' ? $name : (Str::before($email, '@') ?: 'Hub User');

            $newUser = new User([
                'name' => $displayName,
                'email' => $email,
                'password' => null,
            ]);
            $newUser->forceFill(['email_verified_at' => now()])->save();

            SocialAccount::query()->create([
                'user_id' => $newUser->id,
                'provider' => $provider,
                'provider_user_id' => $providerUserId,
                'email' => $email,
            ]);

            return $newUser;
        });

        return $this->completeLogin($request, $user);
    }

    private function linkToAuthenticatedUser(
        string $provider,
        string $providerUserId,
        string $email,
        ActivityLogger $activities,
    ): RedirectResponse {
        /** @var User $user */
        $user = Auth::user();

        $conflict = SocialAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->where('user_id', '!=', $user->id)
            ->exists();

        if ($conflict) {
            return redirect()->route('security.edit')->withErrors([
                'social' => __('This :provider account is already linked to another Hub user.', ['provider' => ucfirst($provider)]),
            ]);
        }

        SocialAccount::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'provider' => $provider,
            ],
            [
                'provider_user_id' => $providerUserId,
                'email' => $email !== '' ? $email : null,
            ],
        );

        $this->logSocialEvent($user, 'user.social_linked', $provider, $activities);

        return redirect()->route('security.edit')->with('status', __('Connected :provider.', ['provider' => ucfirst($provider)]));
    }

    private function completeLogin(Request $request, User $user): RedirectResponse
    {
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => false,
            ]);

            TwoFactorAuthenticationChallenged::dispatch($user);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    private function hasVerifiedProviderEmail(SocialiteUser $socialUser): bool
    {
        $raw = property_exists($socialUser, 'user') && is_array($socialUser->user)
            ? $socialUser->user
            : [];

        if (array_key_exists('email_verified', $raw)) {
            return (bool) filter_var($raw['email_verified'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('verified_email', $raw)) {
            return (bool) filter_var($raw['verified_email'], FILTER_VALIDATE_BOOLEAN);
        }

        return false;
    }

    private function driver(string $provider): Provider
    {
        $driver = Socialite::driver($provider);

        if ($provider === SocialAccount::PROVIDER_APPLE && method_exists($driver, 'stateless')) {
            return $driver->stateless();
        }

        return $driver;
    }

    private function abortUnlessValidProvider(string $provider): void
    {
        abort_unless(
            in_array($provider, SocialAccount::PROVIDERS, true) && self::isProviderConfigured($provider),
            404,
        );
    }

    private function logSocialEvent(User $user, string $event, string $provider, ActivityLogger $activities): void
    {
        $workspace = app(CurrentWorkspace::class)->get() ?? $user->workspaces()->first();

        if ($workspace === null) {
            return;
        }

        $activities->log(
            workspace: $workspace,
            subject: $user,
            event: $event,
            actor: $user,
            properties: ['provider' => $provider],
        );
    }
}
