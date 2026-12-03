<?php

namespace App\Providers;

use App\Models\User;
use App\Services\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Apple\AppleExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthEmails();
        $this->configureGates();

        Event::listen(SocialiteWasCalled::class, AppleExtendSocialite::class.'@handle');
    }

    protected function configureGates(): void
    {
        Gate::define('admin-feedback', function (User $user): bool {
            $adminEmail = config('hub.admin_email');
            if (! is_string($adminEmail) || $adminEmail === '') {
                return false;
            }

            if (! $user->hasVerifiedEmail() || $user->two_factor_confirmed_at === null) {
                return false;
            }

            return hash_equals(strtolower($adminEmail), strtolower($user->email));
        });
    }

    protected function configureAuthEmails(): void
    {
        VerifyEmail::toMailUsing(function (object $notifiable, string $url): MailMessage {
            $name = isset($notifiable->name) && is_string($notifiable->name) && $notifiable->name !== ''
                ? $notifiable->name
                : __('there');
            $expireMinutes = (int) config('auth.verification.expire', 60);

            return (new MailMessage)
                ->subject(__('Confirm your email for Hub'))
                ->view(['mail.verify-email', 'mail.verify-email-text'], [
                    'name' => $name,
                    'url' => $url,
                    'expireMinutes' => $expireMinutes,
                ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? $notifiable->getEmailForPasswordReset()
                : '';
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $email,
            ], false));
            $broker = (string) config('auth.defaults.passwords', 'users');
            $expireMinutes = (int) config("auth.passwords.{$broker}.expire", 60);

            return (new MailMessage)
                ->subject(__('Reset your Hub password'))
                ->view(['mail.reset-password', 'mail.reset-password-text'], [
                    'url' => $url,
                    'expireMinutes' => $expireMinutes,
                ]);
        });
    }

    public static function configureUrls(bool $production): void
    {
        if ($production) {
            $appUrl = config('app.url');
            if (is_string($appUrl) && $appUrl !== '') {
                URL::forceRootUrl($appUrl);
            }
            URL::forceScheme('https');

            return;
        }

        URL::forceRootUrl(null);
        URL::forceScheme(null);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        static::configureUrls(app()->isProduction());

        $trustedProxies = config('hub.trusted_proxies', []);
        if (is_array($trustedProxies) && $trustedProxies !== []) {
            TrustProxies::at($trustedProxies);
        }

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
