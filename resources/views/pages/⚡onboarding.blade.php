<?php

use App\Actions\CreateWorkspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth'), Title('Create your workspace')] class extends Component
{
    public string $name = '';

    public string $currency = 'USD';

    public string $timezone = 'UTC';

    public string $contactEmail = '';

    public function mount(): void
    {
        if (app(CurrentWorkspace::class)->get() !== null) {
            $this->redirectRoute('dashboard', navigate: true);

            return;
        }

        $this->contactEmail = Auth::user()->email;
    }

    public function createWorkspace(CreateWorkspace $action): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'uppercase', Rule::in(array_keys(Currency::FRACTION_DIGITS))],
            'timezone' => ['required', 'timezone'],
            'contactEmail' => ['nullable', 'email', 'max:255'],
        ]);

        $action->handle(Auth::user(), [
            'name' => $validated['name'],
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
            'contact_email' => $validated['contactEmail'] ?: null,
        ]);

        $this->redirectRoute('dashboard', navigate: true);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function currencies(): array
    {
        return array_keys(Currency::FRACTION_DIGITS);
    }

    /**
     * @return array<string, list<string>>
     */
    #[Computed]
    public function timezoneGroups(): array
    {
        $timezones = DateTimeZone::listIdentifiers();
        sort($timezones);

        return collect($timezones)
            ->mapToGroups(fn (string $timezone): array => [Str::before($timezone, '/') ?: 'Other' => $timezone])
            ->map(fn ($group) => $group->values()->all())
            ->all();
    }
};
?>

<div class="flex flex-col gap-6" x-data="{ init() { if (! $wire.timezone || $wire.timezone === 'UTC') { const tz = Intl.DateTimeFormat().resolvedOptions().timeZone; if (tz) $wire.set('timezone', tz, false); } } }">
    <x-auth-header :title="__('Set up your workspace')" :description="__('Enter your business details to start tracking clients and expected payments.')" />

    <form wire:submit="createWorkspace" class="flex flex-col gap-5">
        <x-ui.input name="name" wire:model="name" :label="__('Business name')" placeholder="Northstar Studio" required autofocus />

        <x-ui.select name="currency" wire:model="currency" :label="__('Currency')" :searchable="true" required>
            @foreach ($this->currencies as $currencyCode)
                <option value="{{ $currencyCode }}">{{ $currencyCode }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select name="timezone" wire:model="timezone" :label="__('Timezone')" :searchable="true" required>
            @foreach ($this->timezoneGroups as $region => $timezones)
                <optgroup label="{{ $region }}">
                    @foreach ($timezones as $timezoneOption)
                        <option value="{{ $timezoneOption }}">{{ str_replace('_', ' ', $timezoneOption) }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </x-ui.select>

        <x-ui.input name="contactEmail" wire:model="contactEmail" type="email" :label="__('Contact email')" placeholder="billing@northstar.test" />

        <x-ui.button type="submit" variant="primary" icon="check" class="w-full">
            {{ __('Create workspace') }}
        </x-ui.button>
    </form>
</div>
