<?php

use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Support\Currency;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Workspace settings')] class extends Component
{
    public string $name = '';

    public string $currency = 'USD';

    public string $timezone = 'UTC';

    public string $contactEmail = '';

    public string $countryCode = '';

    public function mount(): void
    {
        $workspace = $this->workspace();

        $this->name = $workspace->name;
        $this->currency = $workspace->currency;
        $this->timezone = $workspace->timezone;
        $this->contactEmail = $workspace->contact_email ?? '';
        $this->countryCode = $workspace->country_code ?? '';
    }

    public function updateWorkspaceSettings(): void
    {
        $workspace = $this->workspace();
        $currencyLocked = $this->currencyLocked;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => $currencyLocked
                ? ['sometimes']
                : ['required', 'string', 'size:3', 'uppercase', Rule::in([...array_keys(Currency::FRACTION_DIGITS), $workspace->currency])],
            'timezone' => ['required', 'timezone'],
            'contactEmail' => [$workspace->client_reminders_enabled ? 'required' : 'nullable', 'email', 'max:255'],
            'countryCode' => ['nullable', 'string', 'size:2', 'uppercase'],
        ]);

        $workspace->update([
            'name' => $validated['name'],
            'currency' => $currencyLocked ? $workspace->currency : $validated['currency'],
            'timezone' => $validated['timezone'],
            'contact_email' => $validated['contactEmail'] ?: null,
            'country_code' => $validated['countryCode'] ?: null,
        ]);

        if ($currencyLocked) {
            $this->currency = $workspace->currency;
        }

        $this->dispatch('notify', message: __('Workspace settings updated.'));
    }

    #[Computed]
    public function currencyLocked(): bool
    {
        return $this->workspace()->purchases()->exists();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function currencies(): array
    {
        return array_values(array_unique([...array_keys(Currency::FRACTION_DIGITS), $this->currency]));
    }

    /**
     * @return array<string, list<string>>
     */
    #[Computed]
    public function timezoneGroups(): array
    {
        $timezones = array_values(array_unique([...DateTimeZone::listIdentifiers(), $this->timezone]));
        sort($timezones);

        return collect($timezones)
            ->mapToGroups(fn (string $timezone): array => [Str::before($timezone, '/') ?: 'Other' => $timezone])
            ->map(fn ($group) => $group->values()->all())
            ->all();
    }

    private function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Workspace')" :subheading="__('Set the business name, currency, timezone, and contact email used in this workspace.')">
        <form wire:submit="updateWorkspaceSettings" class="space-y-6">
            <x-ui.input name="name" wire:model="name" :label="__('Business name')" autocomplete="organization" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-1.5">
                    <x-ui.input name="contactEmail" wire:model="contactEmail" type="email" :label="__('Contact email')" placeholder="billing@yourstudio.com" :required="$this->workspace()->client_reminders_enabled" />
                    <x-ui.text size="xs">{{ __("Clients' replies to reminders go here.") }}</x-ui.text>
                </div>
                <x-ui.input name="countryCode" wire:model="countryCode" maxlength="2" :label="__('Country code (optional)')" placeholder="US" />
            </div>

            <div class="grid gap-2">
                <x-ui.select name="currency" wire:model="currency" :label="__('Currency')" :searchable="! $this->currencyLocked" :disabled="$this->currencyLocked" required>
                    @foreach ($this->currencies as $currencyCode)
                        <option value="{{ $currencyCode }}">{{ $currencyCode }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.text size="xs">
                    {{ $this->currencyLocked ? __('Currency cannot be changed once purchases exist in this workspace.') : __('Used for all purchases in this workspace.') }}
                </x-ui.text>
            </div>

            <div class="grid gap-2">
                <x-ui.select name="timezone" wire:model="timezone" :label="__('Timezone')" :searchable="true" required>
                    @foreach ($this->timezoneGroups as $region => $timezones)
                        <optgroup label="{{ $region }}">
                            @foreach ($timezones as $timezoneOption)
                                <option value="{{ $timezoneOption }}">{{ str_replace('_', ' ', $timezoneOption) }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-ui.select>
                <x-ui.text size="xs">{{ __('Used to calculate due dates, overdue status, and daily email timing.') }}</x-ui.text>
            </div>

            <div class="flex justify-end border-t border-zinc-200 pt-5 dark:border-zinc-800">
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save workspace settings') }}</x-ui.button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
