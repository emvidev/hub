<?php

use App\Jobs\DeleteAccountJob;
use App\Jobs\ExportWorkspaceDataJob;
use App\Actions\SendSetPasswordLink;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\ActionRateLimiter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Data & account')] class extends Component
{
    public string $password = '';

    public bool $showDeleteModal = false;

    public function requestExport(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $retryAfter = ActionRateLimiter::hitOrFail('export-data', $user->id, 3);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('export', trans_choice('Too many export requests. Please try again in :count minute.|Too many export requests. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        ExportWorkspaceDataJob::dispatch($this->workspace()->id, $user->id);

        $this->dispatch('notify', message: __('Your export is being prepared. We will email a download link to :email shortly.', ['email' => $user->email]));
    }

    public function sendSetPasswordEmail(SendSetPasswordLink $action): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        $this->resetErrorBag('setPassword');
        $result = $action->handle($user);
        $this->showDeleteModal = false;
        $this->dispatch('notify', message: $result['message']);
        if (! $result['ok']) {
            $this->addError('setPassword', $result['message']);
        }
    }

    public function deleteAccount(): void
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            abort(403);
        }

        if (! $user->hasPassword()) {
            $this->addError('password', __('Set a password first before deleting your account.'));

            return;
        }

        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        $this->workspace()->update([
            'client_reminders_enabled' => false,
            'digest_enabled' => false,
        ]);

        DeleteAccountJob::dispatch($user->id);

        Auth::guard('web')->logout();
        Session::invalidate();
        Session::regenerateToken();

        $this->redirect('/', navigate: true);
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout>
        <div class="flex flex-col divide-y divide-zinc-200 dark:divide-zinc-800">
            <div class="flex flex-col gap-4 p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <x-ui.heading size="lg">{{ __('Export workspace data') }}</x-ui.heading>
                        <x-ui.text class="mt-1">
                            {{ __('Download a ZIP archive containing CSV files for your clients, catalog items, purchases, and payments. A 24-hour download link will be emailed to you.') }}
                        </x-ui.text>
                    </div>
                    <x-ui.button type="button" variant="outline" icon="download" wire:click="requestExport" class="shrink-0">
                        {{ __('Export data') }}
                    </x-ui.button>
                </div>

                @error('export')
                    <x-ui.callout color="amber" :heading="__('Rate limit reached')">
                        {{ $message }}
                    </x-ui.callout>
                @enderror
            </div>

            <div class="flex flex-col gap-4 p-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <x-ui.heading size="lg" class="text-red-600 dark:text-red-400">{{ __('Delete account') }}</x-ui.heading>
                        <x-ui.text class="mt-1">
                            {{ __('Permanently delete your workspace, clients, purchases, payments, and user account. This action cannot be undone.') }}
                        </x-ui.text>
                    </div>
                    <x-ui.button type="button" variant="danger" icon="trash" wire:click="$set('showDeleteModal', true)" class="shrink-0">
                        {{ __('Delete account') }}
                    </x-ui.button>
                </div>
            </div>
        </div>

        <x-ui.modal wire:model="showDeleteModal" :flush="true" class="max-w-md">
            @if (! auth()->user()?->hasPassword())
                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                        <x-ui.heading size="lg">{{ __('Set a password first') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5">{{ __('You need a password to confirm account deletion.') }}</x-ui.text>
                    </div>
                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-zinc-200 px-6 py-4 dark:border-zinc-800">
                        <x-ui.button type="button" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                        <x-ui.button type="button" variant="primary" wire:click="sendSetPasswordEmail">{{ __('Email me a set-password link') }}</x-ui.button>
                    </div>
                </div>
            @else
                <form wire:submit="deleteAccount" class="flex min-h-0 flex-1 flex-col">
                    <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                        <x-ui.heading size="lg">{{ __('Delete your account') }}</x-ui.heading>
                        <x-ui.text class="mt-0.5">{{ __('Enter your password to permanently delete your workspace and account.') }}</x-ui.text>
                    </div>

                    <div class="flex-1 space-y-4 px-6 py-5">
                        <x-ui.input name="password" wire:model="password" type="password" :label="__('Current password')" placeholder="••••••••" required autofocus />
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-zinc-200 px-6 py-4 dark:border-zinc-800">
                        <x-ui.button type="button" variant="ghost" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
                        <x-ui.button type="submit" variant="danger">{{ __('Permanently delete') }}</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.modal>
    </x-pages::settings.layout>
</section>
