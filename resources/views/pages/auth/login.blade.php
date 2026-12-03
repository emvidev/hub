<x-layouts::auth.split :title="__('Log in')">
    <div class="flex flex-col gap-5">
        <x-auth-header :title="__('Log in to your account')" :description="__('Enter your email and password below to log in')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-auth.social-buttons />

        <x-passkey-verify />

        <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4">
            @csrf

            <!-- Email Address -->
            <x-ui.input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                inputmode="email"
                required
                autofocus
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <div class="relative">
                <x-ui.input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                @if (Route::has('password.request'))
                    <a class="absolute top-0 inline-flex min-h-6 items-center text-sm font-medium text-ink underline decoration-border-subtle underline-offset-4 end-0 hover:decoration-ink" href="{{ route('password.request') }}" wire:navigate>
                        {{ __('Forgot your password?') }}
                    </a>
                @endif
            </div>

            <!-- Remember Me -->
            <x-ui.checkbox name="remember" :label="__('Remember me')" :checked="old('remember')" />

            <div class="flex items-center justify-end pt-1">
                <x-ui.button variant="primary" type="submit" icon="right-to-bracket" class="min-h-11 w-full" data-test="login-button">
                    {{ __('Log in') }}
                </x-ui.button>
            </div>
        </form>

        <div class="space-x-1 text-center text-sm text-ink-muted rtl:space-x-reverse">
            <span>{{ __('Don\'t have an account?') }}</span>
            <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink" wire:navigate>{{ __('Sign up') }}</a>
        </div>
    </div>
</x-layouts::auth.split>
