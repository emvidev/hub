<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public ?string $selectedUserId = null;

    public function mount(): void
    {
        abort_unless(Gate::allows('admin'), 404);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectUser(string $userId): void
    {
        abort_unless(Gate::allows('admin'), 404);
        $this->selectedUserId = $userId;
        unset($this->selectedUser);
    }

    #[On('plan-updated')]
    public function refreshAfterPlanUpdate(): void
    {
        unset($this->users, $this->selectedUser);
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        abort_unless(Gate::allows('admin'), 404);

        $query = User::query()
            ->with([
                'socialAccounts',
                'workspaces',
            ])
            ->addSelect([
                'last_seen_at' => DB::table('sessions')
                    ->selectRaw('MAX(last_activity)')
                    ->whereColumn('sessions.user_id', 'users.id'),
            ]);

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
            $query->where(function ($q) use ($like): void {
                $q->where('email', 'like', $like)
                    ->orWhere('name', 'like', $like);
            });
        }

        return $query->latest('created_at')->paginate(25);
    }

    #[Computed]
    public function selectedUser(): ?User
    {
        if ($this->selectedUserId === null) {
            return null;
        }

        return User::query()
            ->with(['socialAccounts', 'workspaces'])
            ->addSelect([
                'last_seen_at' => DB::table('sessions')
                    ->selectRaw('MAX(last_activity)')
                    ->whereColumn('sessions.user_id', 'users.id'),
            ])
            ->find($this->selectedUserId);
    }

    public function signInMethodsLabel(User $user): string
    {
        $methods = [];
        if ($user->hasPassword()) {
            $methods[] = __('Password');
        }
        foreach ($user->socialAccounts as $account) {
            $methods[] = ucfirst($account->provider);
        }

        return $methods !== [] ? implode(', ', array_unique($methods)) : '—';
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6 lg:p-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2.5">
                <x-ui.heading size="xl" level="1">{{ __('Users') }}</x-ui.heading>
                <span class="inline-flex items-center rounded-full border border-violet-200 bg-violet-50 px-2.5 py-0.5 text-xs font-semibold text-violet-700 dark:border-violet-800 dark:bg-violet-950/60 dark:text-violet-300">
                    {{ __('Admin') }}
                </span>
            </div>
            <p class="mt-1 text-sm text-ink-muted">{{ __('Accounts, sign-in methods, verification status, and owned workspaces.') }}</p>
        </div>

        <div class="w-full sm:w-72">
            <x-ui.input wire:model.live.debounce.300ms="search" :placeholder="__('Search email or name…')" />
        </div>
    </div>

    <div class="overflow-x-auto rounded-xl border border-border-subtle bg-surface">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-border-subtle bg-surface-subtle/60 text-xs font-medium text-ink-muted">
                <tr>
                    <th class="px-4 py-3">{{ __('Email') }}</th>
                    <th class="px-4 py-3">{{ __('Name') }}</th>
                    <th class="px-4 py-3">{{ __('Signed up') }}</th>
                    <th class="px-4 py-3">{{ __('Verified') }}</th>
                    <th class="px-4 py-3">{{ __('Sign-in') }}</th>
                    <th class="px-4 py-3">{{ __('2FA') }}</th>
                    <th class="px-4 py-3">{{ __('Workspaces') }}</th>
                    <th class="px-4 py-3">{{ __('Last seen') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border-subtle">
                @forelse ($this->users as $u)
                    @php
                        $lastSeen = is_numeric($u->last_seen_at) && (int) $u->last_seen_at > 0
                            ? CarbonImmutable::createFromTimestamp((int) $u->last_seen_at, 'Asia/Jakarta')->format('M j, Y H:i')
                            : '—';
                    @endphp
                    <tr wire:click="selectUser('{{ $u->id }}')" class="cursor-pointer hover:bg-surface-subtle/60">
                        <td class="px-4 py-3 font-medium text-ink">{{ $u->email }}</td>
                        <td class="px-4 py-3 text-ink">{{ $u->name }}</td>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">{{ CarbonImmutable::parse($u->created_at)->timezone('Asia/Jakarta')->format('M j, Y') }}</td>
                        <td class="px-4 py-3">{{ $u->hasVerifiedEmail() ? __('Yes') : __('No') }}</td>
                        <td class="px-4 py-3 text-ink-muted">{{ $this->signInMethodsLabel($u) }}</td>
                        <td class="px-4 py-3">{{ $u->two_factor_confirmed_at !== null ? __('On') : __('Off') }}</td>
                        <td class="px-4 py-3 text-xs text-ink-muted">
                            @foreach ($u->workspaces as $ws)
                                <div>{{ $ws->name }} ({{ $ws->pivot->role ?? 'member' }} · {{ ucfirst($ws->effectivePlan()) }})</div>
                            @endforeach
                        </td>
                        <td class="px-4 py-3 tabular-nums text-ink-muted">{{ $lastSeen }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-sm text-ink-muted">{{ __('No matching users.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->users->links() }}

    @if ($this->selectedUser !== null)
        @php($selUser = $this->selectedUser)
        <x-ui.modal wire:model="selectedUserId" :flush="true" class="max-w-xl">
            <div class="flex min-h-0 flex-1 flex-col">
                <div class="flex shrink-0 items-center justify-between border-b border-border-subtle px-6 py-4">
                    <div>
                        <x-ui.heading size="lg">{{ $selUser->name }}</x-ui.heading>
                        <x-ui.text size="xs" class="mt-0.5">{{ $selUser->email }}</x-ui.text>
                    </div>
                    <x-ui.button type="button" size="sm" variant="ghost" wire:click="$set('selectedUserId', null)">{{ __('Close') }}</x-ui.button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5 text-sm">
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-border-subtle p-3.5 text-xs">
                        <div>
                            <span class="text-ink-muted">{{ __('Verified:') }}</span>
                            <span class="font-medium text-ink">{{ $selUser->hasVerifiedEmail() ? __('Yes') : __('No') }}</span>
                        </div>
                        <div>
                            <span class="text-ink-muted">{{ __('2FA:') }}</span>
                            <span class="font-medium text-ink">{{ $selUser->two_factor_confirmed_at !== null ? __('On') : __('Off') }}</span>
                        </div>
                        <div>
                            <span class="text-ink-muted">{{ __('Sign-in:') }}</span>
                            <span class="font-medium text-ink">{{ $this->signInMethodsLabel($selUser) }}</span>
                        </div>
                        <div>
                            <span class="text-ink-muted">{{ __('Signed up:') }}</span>
                            <span class="font-medium text-ink">{{ CarbonImmutable::parse($selUser->created_at)->timezone('Asia/Jakarta')->format('M j, Y') }}</span>
                        </div>
                    </div>

                    <div>
                        <a href="{{ route('admin.emails', ['search' => $selUser->email]) }}" wire:navigate class="text-xs font-medium text-ink underline underline-offset-4 hover:text-ink-muted">
                            {{ __('View failed/bounced emails for this address') }}
                        </a>
                    </div>

                    @foreach ($selUser->workspaces->where('pivot.role', 'owner') as $ownedWs)
                        <div class="space-y-3 rounded-xl border border-border-subtle p-4">
                            <div class="flex items-center justify-between">
                                <p class="font-medium text-ink">{{ $ownedWs->name }}</p>
                                <span class="text-xs text-ink-muted">
                                    {{ ucfirst($ownedWs->effectivePlan()) }}
                                    @if ($ownedWs->isPro() && $ownedWs->plan_expires_at !== null)
                                        · {{ __('until :date', ['date' => CarbonImmutable::parse($ownedWs->plan_expires_at)->timezone('Asia/Jakarta')->format('M j, Y')]) }}
                                    @endif
                                </span>
                            </div>

                            <livewire:pages::admin.plan-actions :workspace-id="$ownedWs->id" :key="'user-plan-'.$ownedWs->id" />
                        </div>
                    @endforeach
                </div>
            </div>
        </x-ui.modal>
    @endif
</div>
