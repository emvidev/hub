<?php

use App\Models\Workspace;
use App\Services\CurrentWorkspace;
use App\Services\PlanEntitlements;
use App\Support\Currency;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Workspace settings')] class extends Component
{
    use WithFileUploads;

    public string $name = '';

    public string $currency = 'USD';

    public string $timezone = 'UTC';

    public string $contactEmail = '';

    public string $brandColor = '';

    public mixed $logo = null;

    public function mount(): void
    {
        $workspace = $this->workspace();

        $this->name = $workspace->name;
        $this->currency = $workspace->currency;
        $this->timezone = $workspace->timezone;
        $this->contactEmail = $workspace->contact_email ?? '';
        $this->brandColor = $workspace->brand_color ?? '';
    }

    public function updateWorkspaceSettings(): void
    {
        $workspace = $this->workspace();
        $currencyLocked = $this->currencyLocked;
        $this->brandColor = trim($this->brandColor);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => $currencyLocked
                ? ['sometimes']
                : ['required', 'string', 'size:3', 'uppercase', Rule::in([...array_keys(Currency::FRACTION_DIGITS), $workspace->currency])],
            'timezone' => ['required', 'timezone'],
            'contactEmail' => [$workspace->client_reminders_enabled ? 'required' : 'nullable', 'email', 'max:255'],
            'brandColor' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024', 'dimensions:max_width=1000,max_height=1000'],
        ]);

        $logoDisk = (string) config('hub.logo_disk', 'public');
        $logoPath = $workspace->logo_path;
        if ($this->logo instanceof TemporaryUploadedFile) {
            if ($logoPath !== null && $logoPath !== '') {
                Storage::disk($logoDisk)->delete($logoPath);
            }

            $extension = strtolower($this->logo->extension() ?: 'png');
            $filename = Str::random(32).'.'.$extension;
            $logoPath = $this->logo->storePubliclyAs("logos/{$workspace->id}", $filename, $logoDisk) ?: $logoPath;
            $this->logo = null;
        }

        $brandColor = ($validated['brandColor'] ?? '') !== '' ? strtolower($validated['brandColor']) : null;

        $workspace->update([
            'name' => $validated['name'],
            'currency' => $currencyLocked ? $workspace->currency : $validated['currency'],
            'timezone' => $validated['timezone'],
            'contact_email' => $validated['contactEmail'] ?: null,
            'brand_color' => $brandColor,
            'logo_path' => $logoPath,
        ]);

        $this->brandColor = $brandColor ?? '';

        if ($currencyLocked) {
            $this->currency = $workspace->currency;
        }

        $this->dispatch('notify', message: __('Workspace settings updated.'));
    }

    public function removeLogo(): void
    {
        $workspace = $this->workspace();

        if ($workspace->logo_path !== null && $workspace->logo_path !== '') {
            Storage::disk((string) config('hub.logo_disk', 'public'))->delete($workspace->logo_path);
            $workspace->update(['logo_path' => null]);
        }

        $this->logo = null;
        $this->dispatch('notify', message: __('Workspace logo removed.'));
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

    /**
     * @return array{
     *     planLabel: string,
     *     clientsUsage: int,
     *     clientsLimit: int|null,
     *     catalogUsage: int,
     *     catalogLimit: int|null,
     *     purchasesUsage: int,
     *     purchasesLimit: int|null,
     * }
     */
    #[Computed]
    public function planUsage(): array
    {
        $workspace = $this->workspace();
        $entitlements = app(PlanEntitlements::class);

        return [
            'planLabel' => ucfirst((string) $workspace->plan).' '.__('plan'),
            'clientsUsage' => $entitlements->usage($workspace, 'clients'),
            'clientsLimit' => $entitlements->limit($workspace, 'clients'),
            'catalogUsage' => $entitlements->usage($workspace, 'catalog_items'),
            'catalogLimit' => $entitlements->limit($workspace, 'catalog_items'),
            'purchasesUsage' => $entitlements->usage($workspace, 'active_purchases'),
            'purchasesLimit' => $entitlements->limit($workspace, 'active_purchases'),
        ];
    }

    public function workspace(): Workspace
    {
        return app(CurrentWorkspace::class)->get() ?? abort(404);
    }
};
?>

<section class="w-full">
    <x-pages::settings.layout :heading="__('Workspace')" :subheading="__('Set the business name, currency, timezone, and contact email used in this workspace.')">
        <form wire:submit="updateWorkspaceSettings" class="space-y-6">
            <x-ui.input name="name" wire:model="name" :label="__('Business name')" :placeholder="__('e.g. Northstar Studio')" autocomplete="organization" required />

            <div class="grid gap-1.5">
                <x-ui.input name="contactEmail" wire:model="contactEmail" type="email" :label="__('Contact email')" placeholder="billing@yourstudio.com" :required="$this->workspace()->client_reminders_enabled" />
                <x-ui.text size="xs">{{ __("Clients' replies to reminders go here.") }}</x-ui.text>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="grid gap-3 rounded-xl border border-border-subtle p-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-ink">{{ __('Workspace logo (optional)') }}</p>
                            <x-ui.text size="xs">{{ __('PNG or JPG, max 1 MB, up to 1000×1000 px. Shown in the sidebar and client emails.') }}</x-ui.text>
                        </div>

                        @if ($this->workspace()->logoUrl())
                            <div class="flex items-center gap-3">
                                <img src="{{ $this->workspace()->logoUrl() }}" alt="{{ $this->workspace()->name }}" class="h-10 max-w-32 rounded object-contain" />
                                <x-ui.button type="button" size="sm" variant="ghost" wire:click="removeLogo">{{ __('Remove') }}</x-ui.button>
                            </div>
                        @endif
                    </div>

                    <input type="file" wire:model="logo" accept="image/png,image/jpeg" aria-label="{{ __('Workspace logo') }}" class="text-sm text-ink-muted file:mr-3 file:rounded-lg file:border-0 file:bg-surface-subtle file:px-3 file:py-1.5 file:text-xs file:font-medium file:text-ink hover:file:bg-zinc-200 dark:hover:file:bg-zinc-700" />
                    @error('logo')
                        <p class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-col justify-between gap-3 rounded-xl border border-border-subtle p-4">
                    <div>
                        <p class="text-sm font-medium text-ink">{{ __('Client email accent color (optional)') }}</p>
                        <x-ui.text size="xs">{{ __('Used for the top bar, button, and links in client emails. Leave blank for near-black ink.') }}</x-ui.text>
                    </div>

                    <div class="flex items-center gap-2.5">
                        <input
                            type="color"
                            aria-label="{{ __('Pick brand color') }}"
                            value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', $brandColor) ? $brandColor : '#18181b' }}"
                            x-on:input="$wire.set('brandColor', $event.target.value)"
                            class="h-11 w-12 shrink-0 cursor-pointer rounded-xl border border-border-subtle bg-surface p-1"
                        />
                        <div class="flex-1">
                            <x-ui.input name="brandColor" wire:model="brandColor" placeholder="#18181b" maxlength="7" />
                        </div>
                        @if ($brandColor !== '')
                            <x-ui.button type="button" size="sm" variant="ghost" wire:click="$set('brandColor', '')">{{ __('Reset') }}</x-ui.button>
                        @endif
                    </div>
                </div>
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

            <div class="rounded-xl border border-border-subtle bg-surface-subtle/50 p-4">
                <p class="text-sm font-medium text-ink">{{ __('Plan') }}</p>
                <p class="mt-1 text-sm tabular-nums text-ink-muted">
                    {{ $this->planUsage['planLabel'] }}
                    · {{ __(':used of :limit clients', ['used' => $this->planUsage['clientsUsage'], 'limit' => $this->planUsage['clientsLimit'] ?? '∞']) }}
                    · {{ __(':used of :limit catalog items', ['used' => $this->planUsage['catalogUsage'], 'limit' => $this->planUsage['catalogLimit'] ?? '∞']) }}
                    · {{ __(':used of :limit active purchases', ['used' => $this->planUsage['purchasesUsage'], 'limit' => $this->planUsage['purchasesLimit'] ?? '∞']) }}
                </p>
                <div class="mt-2 text-sm">
                    <x-ui.upgrade-contact :workspace="$this->workspace()" />
                </div>
            </div>

            <div class="flex justify-end border-t border-zinc-200 pt-5 dark:border-zinc-800">
                <x-ui.button type="submit" variant="primary" icon="floppy-disk">{{ __('Save workspace settings') }}</x-ui.button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>
