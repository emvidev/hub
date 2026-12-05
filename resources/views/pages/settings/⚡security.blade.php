<?php

use App\Actions\SendSetPasswordLink;
use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\SocialAuthController;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;
use Laravel\Passkeys\Actions\DeletePasskey;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

new #[Title('Security settings')] class extends Component {
    use PasswordValidationRules;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public bool $canManageTwoFactor;

    public bool $twoFactorEnabled;

    public bool $requiresConfirmation;

    #[Locked]
    public bool $canManagePasskeys;

    #[Locked]
    public array $passkeys = [];

    public bool $showDeleteModal = false;

    #[Locked]
    public ?int $deletingPasskeyId = null;

    #[Locked]
    public string $deletingPasskeyName = '';

    /**
     * Mount the component.
     */
    public function mount(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $this->canManageTwoFactor = Features::canManageTwoFactorAuthentication();

        if ($this->canManageTwoFactor) {
            if (Fortify::confirmsTwoFactorAuthentication() && is_null(auth()->user()->two_factor_confirmed_at)) {
                $disableTwoFactorAuthentication(auth()->user());
            }

            $this->twoFactorEnabled = auth()->user()->hasEnabledTwoFactorAuthentication();
            $this->requiresConfirmation = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        $this->canManagePasskeys = Features::canManagePasskeys();

        if ($this->canManagePasskeys) {
            $this->loadPasskeys();
        }
    }

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => $this->currentPasswordRules(),
                'password' => $this->passwordRules(),
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => $validated['password'],
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('notify', message: __('Password updated.'));
    }

    /**
     * Load the user's passkeys.
     */
    public function loadPasskeys(): void
    {
        $this->passkeys = auth()->user()->passkeys()
            ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
            ->latest()
            ->get()
            ->map(fn ($passkey) => [
                'id' => $passkey->id,
                'name' => $passkey->name,
                'authenticator' => $passkey->authenticator,
                'created_at_diff' => $passkey->created_at->diffForHumans(),
                'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
            ])
            ->toArray();
    }

    /**
     * Show the delete confirmation modal.
     */
    public function confirmDelete(int $passkeyId): void
    {
        $passkey = auth()->user()->passkeys()->findOrFail($passkeyId);

        $this->deletingPasskeyId = $passkey->id;
        $this->deletingPasskeyName = $passkey->name;
        $this->showDeleteModal = true;
    }

    /**
     * Delete the passkey.
     */
    public function deletePasskey(DeletePasskey $deletePasskey): void
    {
        if (! $this->deletingPasskeyId) {
            return;
        }

        $passkey = auth()->user()->passkeys()->findOrFail($this->deletingPasskeyId);

        $deletePasskey(auth()->user(), $passkey);

        $this->closeDeleteModal();
        $this->loadPasskeys();
    }

    /**
     * Close the delete confirmation modal.
     */
    public function closeDeleteModal(): void
    {
        $this->showDeleteModal = false;
        $this->deletingPasskeyId = null;
        $this->deletingPasskeyName = '';
    }

    /**
     * Handle the two-factor authentication enabled event.
     */
    #[On('two-factor-enabled')]
    public function onTwoFactorEnabled(): void
    {
        $this->twoFactorEnabled = true;
    }

    /**
     * Disable two-factor authentication for the user.
     */
    public function disable(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): void
    {
        $disableTwoFactorAuthentication(auth()->user());

        $this->twoFactorEnabled = false;
    }

    public function sendSetPasswordEmail(SendSetPasswordLink $action): void
    {
        /** @var User $user */
        $user = Auth::user();
        $this->resetErrorBag('setPassword');
        $result = $action->handle($user);
        $this->dispatch('notify', message: $result['message']);
        if (! $result['ok']) {
            $this->addError('setPassword', $result['message']);
        }
    }

    public function disconnectSocialAccount(string $provider, ActivityLogger $activities): void
    {
        if (! in_array($provider, SocialAccount::PROVIDERS, true)) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $account = $user->socialAccounts()->where('provider', $provider)->first();
        if ($account === null) {
            return;
        }

        if (! $user->hasPassword() && $user->socialAccounts()->count() <= 1) {
            $this->addError('social', __("You can't disconnect your only sign-in method. Set a password first or connect another provider."));

            return;
        }

        $account->delete();

        $workspace = app(CurrentWorkspace::class)->get() ?? $user->workspaces()->first();
        if ($workspace !== null) {
            $activities->log(
                workspace: $workspace,
                subject: $user,
                event: 'user.social_unlinked',
                actor: $user,
                properties: ['provider' => $provider],
            );
        }

        $this->dispatch('notify', message: __('Disconnected :provider.', ['provider' => ucfirst($provider)]));
    }
}; ?>

<section class="w-full">
    <x-ui.heading level="2" class="sr-only">{{ __('Security settings') }}</x-ui.heading>

    <x-pages::settings.layout :heading="__('Update password')" :subheading="__('Ensure your account is using a long, random password to stay secure')">
        @if (! auth()->user()->hasPassword())
            <div class="space-y-3 rounded-xl border border-border-subtle bg-surface-subtle p-4">
                <p class="text-sm font-medium text-ink">{{ __('Set a password first') }}</p>
                <p class="text-xs leading-relaxed text-ink-muted">
                    {{ __('Your account signs in with Google or Apple and does not have a password yet.') }}
                </p>
                <x-ui.button type="button" variant="primary" wire:click="sendSetPasswordEmail">
                    {{ __('Email me a set-password link') }}
                </x-ui.button>
                @error('setPassword')
                    <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>
        @else
            <form method="POST" wire:submit="updatePassword" class="space-y-6">
                <x-ui.input
                    wire:model="current_password"
                    :label="__('Current password')"
                    type="password"
                    placeholder="••••••••"
                    required
                    autocomplete="current-password"
                    viewable
                />
                <x-ui.input
                    wire:model="password"
                    :label="__('New password')"
                    type="password"
                    placeholder="••••••••"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />
                <x-ui.input
                    wire:model="password_confirmation"
                    :label="__('Confirm password')"
                    type="password"
                    placeholder="••••••••"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <div class="flex items-center gap-4">
                    <x-ui.button variant="primary" type="submit" icon="floppy-disk" data-test="update-password-button">
                        {{ __('Save') }}
                    </x-ui.button>
                </div>
            </form>
        @endif

        <section class="mt-12 space-y-4">
            <div>
                <x-ui.heading>{{ __('Sign-in methods') }}</x-ui.heading>
                <x-ui.text>{{ __('Connect Google or Apple to sign in without a password.') }}</x-ui.text>
            </div>

            @if (session('status'))
                <p class="text-xs font-medium text-emerald-700 dark:text-emerald-400">{{ session('status') }}</p>
            @endif
            @error('social')
                <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            @php
                $connectedAccounts = auth()->user()->socialAccounts()->get()->keyBy('provider');
            @endphp
            <div class="divide-y divide-border-subtle rounded-xl border border-border-subtle bg-surface">
                @foreach ([\App\Models\SocialAccount::PROVIDER_GOOGLE => 'Google', \App\Models\SocialAccount::PROVIDER_APPLE => 'Apple'] as $providerKey => $providerLabel)
                    @php
                        $linked = $connectedAccounts->get($providerKey);
                        $configured = \App\Http\Controllers\SocialAuthController::isProviderConfigured($providerKey);
                    @endphp
                    <div class="flex items-center justify-between gap-4 px-4 py-3.5">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-ink">{{ $providerLabel }}</p>
                            <p class="truncate text-xs text-ink-muted">
                                @if ($linked)
                                    {{ __('Connected') }}@if ($linked->email) · {{ $linked->email }}@endif
                                @else
                                    {{ __('Not connected') }}
                                @endif
                            </p>
                        </div>
                        @if ($linked)
                            <x-ui.button type="button" size="sm" variant="secondary" wire:click="disconnectSocialAccount('{{ $providerKey }}')">
                                {{ __('Disconnect') }}
                            </x-ui.button>
                        @elseif ($configured)
                            <a href="{{ route('auth.social.redirect', $providerKey) }}" class="inline-flex min-h-9 items-center rounded-xl border border-border-subtle bg-surface px-3 text-xs font-medium text-ink hover:bg-surface-subtle">
                                {{ __('Connect') }}
                            </a>
                        @else
                            <span class="text-xs text-ink-muted">{{ __('Unavailable') }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        @if ($canManageTwoFactor)
            <section class="mt-12">
                <x-ui.heading>{{ __('Two-factor authentication') }}</x-ui.heading>
                <x-ui.text>{{ __('Manage your two-factor authentication settings') }}</x-ui.text>

                <div class="flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    @if ($twoFactorEnabled)
                        <div class="space-y-4">
                            <x-ui.text>
                                {{ __('You will be prompted for a secure, random pin during login, which you can retrieve from the TOTP-supported application on your phone.') }}
                            </x-ui.text>

                            <div class="flex justify-start">
                                <x-ui.button
                                    variant="danger"
                                    icon="ban"
                                    wire:click="disable"
                                >
                                    {{ __('Disable 2FA') }}
                                </x-ui.button>
                            </div>

                            <livewire:pages::settings.two-factor.recovery-codes :$requiresConfirmation />
                        </div>
                    @else
                        <div class="space-y-4">
                            <x-ui.text variant="subtle">
                                {{ __('When you enable two-factor authentication, you will be prompted for a secure pin during login. This pin can be retrieved from a TOTP-supported application on your phone.') }}
                            </x-ui.text>

                            <x-ui.button variant="primary" icon="shield" wire:click="$dispatch('start-two-factor-setup')">
                                {{ __('Enable 2FA') }}
                            </x-ui.button>

                            <livewire:pages::settings.two-factor-setup-modal :requires-confirmation="$requiresConfirmation" />
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if ($canManagePasskeys)
            <section class="mt-12">
                <x-ui.heading>{{ __('Passkeys') }}</x-ui.heading>
                <x-ui.text>{{ __('Manage your passkeys for passwordless sign-in') }}</x-ui.text>

                <div class="mt-6 flex flex-col w-full mx-auto space-y-6 text-sm" wire:cloak>
                    <div class="border rounded-lg border-zinc-200 dark:border-zinc-700 overflow-hidden">
                        @forelse ($passkeys as $passkey)
                            <div class="flex items-center justify-between p-4 {{ ! $loop->last ? 'border-b border-zinc-200 dark:border-zinc-700' : '' }}">
                                <div class="flex items-center gap-4">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800">
                                        <x-ui.icon name="key" class="text-zinc-400" />
                                    </div>
                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2.5">
                                            <p class="font-medium tracking-tight">{{ $passkey['name'] }}</p>
                                            @if ($passkey['authenticator'])
                                                <x-ui.badge size="sm">{{ $passkey['authenticator'] }}</x-ui.badge>
                                            @endif
                                        </div>
                                        <p class="text-zinc-500 dark:text-zinc-400 text-xs">
                                            {{ __('Added :time', ['time' => $passkey['created_at_diff']]) }}
                                            @if ($passkey['last_used_at_diff'])
                                                <span class="opacity-50 mx-1">/</span>
                                                {{ __('Last used :time', ['time' => $passkey['last_used_at_diff']]) }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                <x-ui.button
                                    variant="ghost"
                                    size="sm"
                                    icon="trash"
                                    wire:click="confirmDelete({{ $passkey['id'] }})"
                                    class="text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/50"
                                />
                            </div>
                        @empty
                            <div class="p-8 text-center">
                                <div class="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <x-ui.icon name="fingerprint" class="text-zinc-400" />
                                </div>
                                <p class="font-medium">{{ __('No passkeys yet') }}</p>
                                <x-ui.text class="mt-1">{{ __('Add a passkey to sign in without a password') }}</x-ui.text>
                            </div>
                        @endforelse
                    </div>

                    <x-passkey-registration />
                </div>
            </section>
        @endif
    </x-pages::settings.layout>

    <x-ui.modal wire:model="showDeleteModal" class="max-w-md md:min-w-md">
        <div class="space-y-6">
            <div class="space-y-2">
                <x-ui.heading size="lg">{{ __('Remove passkey') }}</x-ui.heading>
                <x-ui.text>
                    {{ __('Are you sure you want to remove the passkey ":name"? You will no longer be able to use it to sign in.', ['name' => $deletingPasskeyName]) }}
                </x-ui.text>
            </div>

            <div class="flex gap-3 justify-end">
                <x-ui.button
                    variant="outline"
                    icon="xmark"
                    wire:click="closeDeleteModal"
                >
                    {{ __('Cancel') }}
                </x-ui.button>
                <x-ui.button
                    variant="danger"
                    icon="trash"
                    wire:click="deletePasskey"
                >
                    {{ __('Remove passkey') }}
                </x-ui.button>
            </div>
        </div>
    </x-ui.modal>
</section>
