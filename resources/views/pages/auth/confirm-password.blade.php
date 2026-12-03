<x-layouts::auth :title="__('Confirm password')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Confirm password')"
            :description="__('This is a secure area of the application. Please confirm your password before continuing.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        @if (! auth()->user()?->hasPassword())
            <div class="space-y-4 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                <p class="text-sm font-medium text-ink">{{ __('Set a password first') }}</p>
                <p class="text-xs leading-relaxed text-ink-muted">
                    {{ __('Your account signs in with Google or Apple and does not have a password yet. We can email you a link to set one.') }}
                </p>
                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <input type="hidden" name="email" value="{{ auth()->user()?->email }}" />
                    <x-ui.button variant="primary" type="submit" class="w-full">
                        {{ __('Email me a set-password link') }}
                    </x-ui.button>
                </form>
            </div>
        @else
            <x-passkey-verify
                options-route="passkey.confirm-options"
                submit-route="passkey.confirm"
                :label="__('Confirm with passkey')"
                :loading-label="__('Confirming...')"
                :separator="__('Or confirm with password')"
            />

            <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-6">
                @csrf

                <x-ui.input
                    name="password"
                    :label="__('Password')"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Password')"
                    viewable
                />

                <x-ui.button variant="primary" type="submit" icon="lock" class="w-full" data-test="confirm-password-button">
                    {{ __('Confirm') }}
                </x-ui.button>
            </form>
        @endif
    </div>
</x-layouts::auth>
