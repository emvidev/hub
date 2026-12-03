@php
    $freeClients = config('plans.free.clients');
@endphp
<x-layouts::auth.split :title="__('Register')">
    <div class="flex flex-col gap-5">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <x-auth.social-buttons />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4">
            @csrf
            <x-ui.input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <x-ui.input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                inputmode="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <x-ui.input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-ui.input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <div class="flex items-center justify-end pt-1">
                <x-ui.button type="submit" variant="primary" icon="user-plus" class="min-h-11 w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </x-ui.button>
            </div>
        </form>

        <div class="space-y-1.5 text-center text-xs text-ink-muted">
            <p>{{ __('Free plan: up to :count clients. No card needed.', ['count' => $freeClients]) }}</p>
            <p>
                {{ __('By continuing, you agree to our') }}
                <a href="{{ route('terms') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Terms') }}</a>
                {{ __('and') }}
                <a href="{{ route('privacy') }}" class="underline decoration-border-subtle underline-offset-4 hover:text-ink">{{ __('Privacy Policy') }}</a>.
            </p>
        </div>

        <div class="space-x-1 text-center text-sm text-ink-muted rtl:space-x-reverse">
            <span>{{ __('Already have an account?') }}</span>
            <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink" wire:navigate>{{ __('Log in') }}</a>
        </div>
    </div>
</x-layouts::auth.split>
