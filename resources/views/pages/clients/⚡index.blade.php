<?php

use App\Actions\ImportClients;
use App\Actions\ToggleArchive;
use App\Models\Client;
use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use App\Support\ActionRateLimiter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('Clients')] class extends Component
{
    use WithFileUploads, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = 'active';

    public string $name = '';

    public string $companyName = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $notes = '';

    public bool $remindersEnabled = true;

    public ?string $editingClientId = null;

    public bool $showClientModal = false;

    public bool $showImportModal = false;

    public mixed $csvFile = null;

    /** @var array{preview: list<array{line: int, name: string, company_name: string, email: string, phone: string, error: ?string, duplicate: bool}>, total_rows: int, valid_count: int, invalid_count: int, duplicate_count: int}|null */
    public ?array $importPreview = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedCsvFile(): void
    {
        $this->importPreview = null;
        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $path = $this->csvFile->getRealPath();
        if ($path !== false) {
            $this->importPreview = app(ImportClients::class)->preview($path, $this->workspace());
        }
    }

    public function startCreating(): void
    {
        $this->resetClientForm();
        $this->showClientModal = true;
    }

    public function startImporting(): void
    {
        $this->reset(['csvFile', 'importPreview']);
        $this->resetValidation();
        $this->showImportModal = true;
    }

    public function editClient(string $clientId): void
    {
        $client = Client::query()->findOrFail($clientId);
        Gate::authorize('update', $client);

        $this->editingClientId = $client->id;
        $this->name = $client->name;
        $this->companyName = $client->company_name ?? '';
        $this->email = $client->email ?? '';
        $this->phone = $client->phone ?? '';
        $this->address = $client->address ?? '';
        $this->notes = $client->notes ?? '';
        $this->remindersEnabled = $client->reminders_enabled;
        $this->showClientModal = true;
    }

    public function saveClient(PlanEntitlements $entitlements): void
    {
        $workspace = $this->workspace();

        if ($this->editingClientId === null && ! $entitlements->canCreate($workspace, 'clients')) {
            $limit = $entitlements->limit($workspace, 'clients');
            $this->addError('name', __('You have reached the Free plan limit of :limit active clients.', ['limit' => $limit]));

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'companyName' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'remindersEnabled' => ['boolean'],
        ]);

        $data = [
            'name' => $validated['name'],
            'company_name' => $validated['companyName'] ?: null,
            'email' => $validated['email'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'address' => $validated['address'] ?: null,
            'notes' => $validated['notes'] ?: null,
            'reminders_enabled' => $validated['remindersEnabled'],
        ];

        if ($this->editingClientId === null) {
            Gate::authorize('create', Client::class);
            Client::query()->create($data);
            $message = __('Client added.');
        } else {
            $client = Client::query()->findOrFail($this->editingClientId);
            Gate::authorize('update', $client);
            if ($data['email'] !== $client->email) {
                $data['email_bounced_at'] = null;
            }
            $client->update($data);
            $message = __('Client updated.');
        }

        $this->resetClientForm();
        $this->showClientModal = false;
        unset($this->clients, $this->canCreateClient);

        $this->dispatch('notify', message: $message);
    }

    public function toggleArchive(string $clientId, ToggleArchive $toggleArchive): void
    {
        $client = Client::query()->findOrFail($clientId);
        Gate::authorize('update', $client);

        $result = $toggleArchive->handle($client, $this->workspace());
        unset($this->clients, $this->canCreateClient);

        $this->dispatch('notify', message: $result === 'restored' ? __('Client restored.') : __('Client archived.'));
    }

    public function importCsv(ImportClients $importer): void
    {
        $retryAfter = ActionRateLimiter::hitOrFail('csv-import', Auth::id() ?? $this->workspace()->id, 10);
        if ($retryAfter !== null) {
            $minutes = ActionRateLimiter::minutesRemaining($retryAfter);
            $this->addError('csvFile', trans_choice('Too many CSV imports. Please try again in :count minute.|Too many CSV imports. Please try again in :count minutes.', $minutes, ['count' => $minutes]));

            return;
        }

        $this->validate([
            'csvFile' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $path = $this->csvFile->getRealPath();
        if ($path === false) {
            $this->addError('csvFile', __('Unable to read the uploaded CSV file.'));

            return;
        }

        $result = $importer->handle($path, $this->workspace());

        $this->reset(['csvFile', 'importPreview']);
        $this->showImportModal = false;
        unset($this->clients, $this->canCreateClient);

        $message = __('Imported :imported client(s). Skipped :duplicates duplicate(s), :invalid invalid, :limit over plan limit.', [
            'imported' => $result['imported'],
            'duplicates' => $result['skipped_duplicates'],
            'invalid' => $result['skipped_invalid'],
            'limit' => $result['skipped_limit'],
        ]);

        $this->dispatch('notify', message: $message);
    }

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    #[Computed]
    public function clients(): LengthAwarePaginator
    {
        $today = $this->workspace()->today()->toDateString();

        return Client::query()
            ->when($this->status === 'active', fn (Builder $query): Builder => $query->whereNull('archived_at'))
            ->when($this->status === 'archived', fn (Builder $query): Builder => $query->whereNotNull('archived_at'))
            ->when($this->search !== '', function (Builder $query): void {
                $search = '%'.$this->search.'%';
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('company_name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                });
            })
            ->withCount([
                'charges as open_payments_count' => fn (Builder $query): Builder => $query
                    ->whereNull('charges.paid_at')
                    ->whereNull('charges.voided_at'),
            ])
            ->withSum([
                'charges as overdue_amount_minor' => fn (Builder $query): Builder => $query
                    ->whereNull('charges.paid_at')
                    ->whereNull('charges.voided_at')
                    ->whereDate('charges.due_date', '<', $today),
            ], 'charges.amount_minor')
            ->withMin([
                'charges as next_due_date' => fn (Builder $query): Builder => $query
                    ->whereNull('charges.paid_at')
                    ->whereNull('charges.voided_at'),
            ], 'charges.due_date')
            ->orderBy('name')
            ->paginate(10);
    }

    #[Computed]
    public function duplicateWarning(): ?string
    {
        if ($this->editingClientId !== null || (trim($this->name) === '' && trim($this->email) === '')) {
            return null;
        }

        $exists = Client::query()
            ->where(function (Builder $query): void {
                if (trim($this->email) !== '') {
                    $query->whereRaw('LOWER(email) = ?', [strtolower(trim($this->email))]);
                }
                if (trim($this->name) !== '') {
                    $method = trim($this->email) !== '' ? 'orWhereRaw' : 'whereRaw';
                    $query->{$method}('LOWER(name) = ?', [strtolower(trim($this->name))]);
                }
            })
            ->exists();

        return $exists ? __('A client with a matching name or email already exists in this workspace.') : null;
    }

    #[Computed]
    public function canCreateClient(): bool
    {
        return app(PlanEntitlements::class)->canCreate($this->workspace(), 'clients');
    }

    #[Computed]
    public function clientLimit(): ?int
    {
        return app(PlanEntitlements::class)->limit($this->workspace(), 'clients');
    }

    #[Computed]
    public function currency(): string
    {
        return $this->workspace()->currency;
    }

    private function resetClientForm(): void
    {
        $this->reset(['editingClientId', 'name', 'companyName', 'email', 'phone', 'address', 'notes']);
        $this->remindersEnabled = true;
        $this->resetValidation();
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6 p-6 lg:p-10">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1.5">
            <x-ui.heading size="xl" level="1">{{ __('Clients') }}</x-ui.heading>
            <x-ui.text>{{ __('Keep your client details, notes, and expected payments together.') }}</x-ui.text>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outline" icon="upload" wire:click="startImporting">{{ __('Import CSV') }}</x-ui.button>
            <x-ui.button variant="primary" icon="user-plus" wire:click="startCreating" :disabled="! $this->canCreateClient">{{ __('Add client') }}</x-ui.button>
        </div>
    </header>

    @if (! $this->canCreateClient && $this->clientLimit !== null)
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ __('You have reached the limit of :limit active clients. Archive unused clients to add new ones.', ['limit' => $this->clientLimit]) }}
        </x-ui.callout>
    @endif

    @error('limit')
        <x-ui.callout color="amber" :heading="__('Free plan limit reached')">
            {{ $message }}
        </x-ui.callout>
    @enderror

    <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-baseline gap-2.5">
                <x-ui.heading size="lg">{{ __('Client directory') }}</x-ui.heading>
                <span class="text-sm tabular-nums text-zinc-500 dark:text-zinc-400">{{ trans_choice(':count client|:count clients', $this->clients->total(), ['count' => $this->clients->total()]) }}</span>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <x-ui.input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search clients')" class="w-full sm:w-64" />
                <div class="inline-flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800" role="tablist" aria-label="{{ __('Filter client status') }}">
                    @foreach (['active' => __('Active'), 'archived' => __('Archived')] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('status', '{{ $key }}')"
                            @class([
                                'rounded-md px-3 py-1.5 text-xs font-medium transition-colors duration-150',
                                'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white' => $status === $key,
                                'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white' => $status !== $key,
                            ])
                        >{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($this->clients->isEmpty())
            <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
                <div class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    <x-ui.icon name="users" class="text-zinc-400" />
                </div>
                <x-ui.heading size="lg">{{ $search === '' && $status === 'active' ? __('Add your first client') : __('No clients found') }}</x-ui.heading>
                <x-ui.text class="max-w-md">{{ $search === '' && $status === 'active' ? __('Add the people and businesses you work with, or import them from a CSV file.') : __('Try a different search or status filter.') }}</x-ui.text>
                @if ($search === '' && $status === 'active' && $this->canCreateClient)
                    <x-ui.button variant="primary" icon="user-plus" class="mt-2" wire:click="startCreating">{{ __('Add client') }}</x-ui.button>
                @endif
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs font-medium text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/40 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="px-6 py-3.5">{{ __('Client') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Email') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Open payments') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Overdue') }}</th>
                            <th scope="col" class="px-6 py-3.5">{{ __('Next due') }}</th>
                            <th scope="col" class="px-6 py-3.5 text-right"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @foreach ($this->clients as $client)
                            @php
                                $overdueMinor = (int) ($client->overdue_amount_minor ?? 0);
                                $nextDue = $client->next_due_date ? \Carbon\CarbonImmutable::parse($client->next_due_date)->format('M j, Y') : '—';
                            @endphp
                            <tr wire:key="client-{{ $client->id }}" class="text-zinc-700 transition-colors duration-150 hover:bg-zinc-50/70 dark:text-zinc-200 dark:hover:bg-zinc-800/40">
                                <td class="px-6 py-4">
                                    <a href="{{ route('clients.show', $client) }}" wire:navigate class="font-medium text-zinc-950 transition-colors duration-150 hover:text-indigo-600 dark:text-white dark:hover:text-indigo-400">{{ $client->displayName() }}</a>
                                    @if ($client->company_name && $client->name !== $client->company_name)
                                        <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $client->name }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span>{{ $client->email ?: '—' }}</span>
                                        @if ($client->email_bounced_at !== null)
                                            <x-ui.badge color="red">{{ __('Email bounced') }}</x-ui.badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-6 py-4 tabular-nums">{{ $client->open_payments_count }}</td>
                                <td class="px-6 py-4">
                                    @if ($overdueMinor > 0)
                                        <span class="font-medium text-red-600 dark:text-red-400"><x-ui.money :amount-minor="$overdueMinor" :currency="$this->currency" /></span>
                                    @else
                                        <span class="text-zinc-400">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 tabular-nums text-zinc-600 dark:text-zinc-300">{{ $nextDue }}</td>
                                <td class="px-6 py-4 text-right">
                                    <div class="inline-flex items-center justify-end gap-2 whitespace-nowrap">
                                        <x-ui.button size="sm" variant="outline" icon="circle-info" :href="route('clients.show', $client)" wire:navigate>{{ __('Details') }}</x-ui.button>
                                        <x-ui.button size="sm" variant="outline" icon="pen" wire:click="editClient('{{ $client->id }}')">{{ __('Edit') }}</x-ui.button>
                                        <x-ui.button
                                            size="sm"
                                            variant="outline"
                                            icon="archive"
                                            x-on:click="$dispatch('confirm-action', {
                                                title: @js($client->archived_at === null ? __('Archive client') : __('Restore client')),
                                                message: @js($client->archived_at === null ? __('Archive :name? They will be hidden from pickers and will not receive reminders.', ['name' => $client->name]) : __('Restore :name to active clients?', ['name' => $client->name])),
                                                confirmLabel: @js($client->archived_at === null ? __('Archive') : __('Restore')),
                                                variant: @js($client->archived_at === null ? 'danger' : 'primary'),
                                                componentId: $wire.__instance.id,
                                                method: 'toggleArchive',
                                                params: [@js($client->id)]
                                            })"
                                        >{{ $client->archived_at === null ? __('Archive') : __('Restore') }}</x-ui.button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($this->clients->hasPages())
                <div class="border-t border-zinc-200 p-4 dark:border-zinc-800">{{ $this->clients->links() }}</div>
            @endif
        @endif
    </section>

    <x-ui.modal wire:model="showClientModal" :flush="true" class="md:w-[34rem]">
        <form wire:submit="saveClient" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ $editingClientId ? __('Edit client') : __('Add client') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ $editingClientId ? __('Update contact details and internal notes.') : __('Add a person or business you work with.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                @if ($this->duplicateWarning)
                    <x-ui.callout color="amber" :heading="__('Possible duplicate client')">
                        {{ $this->duplicateWarning }}
                    </x-ui.callout>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="name" wire:model.live.debounce.300ms="name" :label="__('Client name')" required autofocus />
                    <x-ui.input name="companyName" wire:model="companyName" :label="__('Company')" />
                    <x-ui.input name="email" wire:model.live.debounce.300ms="email" :label="__('Email')" type="email" />
                    <x-ui.input name="phone" wire:model="phone" :label="__('Phone')" type="tel" />
                    <x-ui.input name="address" wire:model="address" :label="__('Address')" class="sm:col-span-2" />
                    <x-ui.textarea name="notes" wire:model="notes" :label="__('Internal notes')" rows="3" class="sm:col-span-2" />
                    <div class="border-t border-zinc-200 pt-3 sm:col-span-2 dark:border-zinc-800">
                        <x-ui.switch wire:model="remindersEnabled" :label="__('Allow email reminders')" :description="__('Send payment reminders to this client when workspace client reminders are enabled.')" />
                    </div>
                </div>
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.button variant="ghost" icon="xmark" wire:click="$set('showClientModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button variant="primary" icon="floppy-disk" type="submit">{{ $editingClientId ? __('Save changes') : __('Save client') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal wire:model="showImportModal" :flush="true" class="max-w-2xl">
        <form wire:submit="importCsv" class="flex min-h-0 flex-1 flex-col">
            <div class="shrink-0 border-b border-zinc-200 px-6 py-4 dark:border-zinc-800">
                <x-ui.heading size="lg">{{ __('Import clients from CSV') }}</x-ui.heading>
                <x-ui.text class="mt-0.5">{{ __('Header columns: name (required), company_name, email, phone, address, notes. Max 1,000 rows.') }}</x-ui.text>
            </div>

            <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
                <div class="grid gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ __('CSV file') }}</label>
                        <a href="{{ route('clients.template') }}" class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                            <x-ui.icon name="download" class="w-3" />
                            <span>{{ __('Download template') }}</span>
                        </a>
                    </div>
                    <input type="file" wire:model="csvFile" accept=".csv,text/csv" class="block w-full text-sm text-zinc-700 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-zinc-800 hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-800 dark:file:text-zinc-200" />
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Only name is required. Use commas or semicolons. Clients with an email that already exists are skipped.') }}
                    </p>
                    @error('csvFile') <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                </div>

                @if ($importPreview !== null)
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-xs dark:border-zinc-800 dark:bg-zinc-800/50">
                        <p class="font-medium text-zinc-900 dark:text-white">
                            {{ __('Found :total rows: :valid valid, :duplicates duplicate email(s), :invalid invalid.', [
                                'total' => $importPreview['total_rows'],
                                'valid' => $importPreview['valid_count'],
                                'duplicates' => $importPreview['duplicate_count'],
                                'invalid' => $importPreview['invalid_count'],
                            ]) }}
                        </p>
                    </div>

                    <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-zinc-200 bg-zinc-50 text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/40">
                                <tr>
                                    <th class="px-3 py-2">{{ __('Row') }}</th>
                                    <th class="px-3 py-2">{{ __('Name') }}</th>
                                    <th class="px-3 py-2">{{ __('Email') }}</th>
                                    <th class="px-3 py-2">{{ __('Status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                                @foreach ($importPreview['preview'] as $row)
                                    <tr>
                                        <td class="px-3 py-2 tabular-nums">{{ $row['line'] }}</td>
                                        <td class="px-3 py-2 font-medium">{{ $row['name'] ?: '—' }}</td>
                                        <td class="px-3 py-2">{{ $row['email'] ?: '—' }}</td>
                                        <td class="px-3 py-2">
                                            @if ($row['error'])
                                                <x-ui.badge color="red">{{ $row['error'] }}</x-ui.badge>
                                            @elseif ($row['duplicate'])
                                                <x-ui.badge color="amber">{{ __('Duplicate email (skipped)') }}</x-ui.badge>
                                            @else
                                                <x-ui.badge color="green">{{ __('Ready') }}</x-ui.badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="flex shrink-0 justify-end gap-3 border-t border-zinc-200 bg-zinc-50/80 px-6 py-4 dark:border-zinc-800 dark:bg-zinc-900">
                <x-ui.button variant="ghost" icon="xmark" wire:click="$set('showImportModal', false)">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button variant="primary" icon="upload" type="submit" :disabled="$importPreview === null || $importPreview['valid_count'] === 0">{{ __('Import clients') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
