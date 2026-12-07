<?php

use App\Mail\PasswordAddedNoticeMail;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CurrentWorkspace;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Set password')] class extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public bool $tokenValid = false;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): mixed
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->hasPassword()) {
            session()->flash('status', __('You already have a password.'));

            return $this->redirect(route('security.edit'), navigate: true);
        }

        $this->token = $token;
        /** @var PasswordBroker $broker */
        $broker = Password::broker();
        $this->tokenValid = $broker->tokenExists($user, $token);

        return null;
    }

    public function setPassword(ActivityLogger $activities): mixed
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->hasPassword()) {
            session()->flash('status', __('You already have a password.'));

            return $this->redirect(route('security.edit'), navigate: true);
        }

        /** @var PasswordBroker $broker */
        $broker = Password::broker();
        if (! $broker->tokenExists($user, $this->token)) {
            $this->tokenValid = false;

            return null;
        }

        $this->validate([
            'password' => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
        ]);

        $user->forceFill([
            'password' => Hash::make($this->password),
        ])->save();

        $broker->deleteToken($user);

        session()->regenerate();

        $workspace = app(CurrentWorkspace::class)->get() ?? $user->workspaces()->first();
        if ($workspace !== null) {
            $activities->log(
                workspace: $workspace,
                subject: $user,
                event: 'user.password_set',
                actor: $user,
            );
        }

        try {
            Mail::to($user->email)->send(new PasswordAddedNoticeMail);
        } catch (Throwable $e) {
            report($e);
        }

        session()->flash('status', __('Password set. You can now turn on two-factor login.'));

        return $this->redirect(route('security.edit'), navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-md flex-col gap-6 p-4 py-12 sm:p-6">
    <div>
        <x-ui.heading size="xl" level="1">{{ __('Set your Hub password') }}</x-ui.heading>
        <x-ui.text class="mt-1">{{ __('Add a password to your account so you can turn on two-factor login.') }}</x-ui.text>
    </div>

    <x-ui.card>
        @if (! $tokenValid)
            <div class="space-y-4">
                <x-ui.callout color="amber" :heading="__('Link expired')">
                    {{ __('This link has expired. Request a new one from Settings → Security.') }}
                </x-ui.callout>

                <x-ui.button :href="route('security.edit')" wire:navigate variant="secondary" icon="arrow-left">
                    {{ __('Back to Settings → Security') }}
                </x-ui.button>
            </div>
        @else
            <form wire:submit="setPassword" class="space-y-5">
                <x-ui.input
                    name="password"
                    wire:model="password"
                    :label="__('New password')"
                    type="password"
                    placeholder="••••••••"
                    required
                    autofocus
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <x-ui.input
                    name="password_confirmation"
                    wire:model="password_confirmation"
                    :label="__('Confirm password')"
                    type="password"
                    placeholder="••••••••"
                    required
                    autocomplete="new-password"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />

                <div class="flex items-center justify-end gap-3">
                    <x-ui.button :href="route('security.edit')" wire:navigate variant="ghost">
                        {{ __('Cancel') }}
                    </x-ui.button>
                    <x-ui.button type="submit" variant="primary" icon="lock">
                        {{ __('Set password') }}
                    </x-ui.button>
                </div>
            </form>
        @endif
    </x-ui.card>
</div>
