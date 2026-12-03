@props([
    'label' => null,
    'name' => null,
    'searchable' => false,
    'placeholder' => null,
    'disabled' => false,
])

@php
    $fieldId = $name ?: 'field-'.\Illuminate\Support\Str::random(8);
    $wireModel = $attributes->wire('model');
@endphp

<div {{ $attributes->only(['class'])->class(['grid gap-1.5']) }}>
    @if ($label)
        <label for="{{ $fieldId }}" class="text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    @endif

    @if ($wireModel->value())
        <div
            x-data="{
                value: $wire.entangle(@js($wireModel->value())){{ $wireModel->hasModifier('live') ? '.live' : '' }},
                open: false,
                query: '',
                options: [],
                popupStyle: '',
                init() {
                    this.syncOptions();
                    const observer = new MutationObserver(() => this.syncOptions());
                    observer.observe(this.$refs.sourceSelect, { childList: true, subtree: true });
                },
                syncOptions() {
                    const items = [];
                    this.$refs.sourceSelect.querySelectorAll('option').forEach((option) => {
                        const group = option.parentElement?.tagName === 'OPTGROUP' ? option.parentElement.label : null;
                        items.push({
                            value: option.value,
                            label: option.textContent.trim(),
                            group,
                        });
                    });
                    this.options = items;
                },
                get selectedLabel() {
                    const match = this.options.find(opt => String(opt.value) === String(this.value ?? ''));
                    return match ? match.label : @js($placeholder ?? __('Choose an option'));
                },
                get filteredOptions() {
                    const q = this.query.trim().toLowerCase();
                    if (! q) return this.options;
                    return this.options.filter(opt =>
                        opt.label.toLowerCase().includes(q) ||
                        (opt.group && opt.group.toLowerCase().includes(q))
                    );
                },
                toggle() {
                    if (@js($disabled)) return;
                    this.open = ! this.open;
                    if (this.open) {
                        this.query = '';
                        this.$nextTick(() => {
                            this.positionDropdown();
                            this.$refs.searchInput?.focus();
                        });
                    }
                },
                positionDropdown() {
                    const rect = this.$refs.trigger.getBoundingClientRect();
                    const maxHeight = @js($searchable) ? 280 : 230;
                    const top = window.innerHeight - rect.bottom >= maxHeight + 12
                        ? rect.bottom + 6
                        : Math.max(12, rect.top - maxHeight - 6);
                    this.popupStyle = `top: ${top}px; left: ${rect.left}px; width: ${rect.width}px;`;
                },
                choose(option) {
                    this.value = option.value;
                    this.open = false;
                    this.$nextTick(() => this.$refs.trigger.focus());
                },
            }"
            x-on:click.outside="open = false"
            x-on:keydown.escape.stop="open = false; $nextTick(() => $refs.trigger.focus())"
            x-on:scroll.capture.window="if (open) positionDropdown()"
            x-on:resize.window="if (open) positionDropdown()"
            class="relative"
        >
            <select x-ref="sourceSelect" class="hidden" aria-hidden="true" tabindex="-1">{{ $slot }}</select>

            <button
                id="{{ $fieldId }}"
                x-ref="trigger"
                type="button"
                @click="toggle()"
                @disabled($disabled)
                aria-haspopup="listbox"
                :aria-expanded="open"
                @class([
                    'flex min-h-10 w-full items-center justify-between gap-2 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-left text-sm shadow-xs outline-none transition-colors duration-150 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-zinc-700 dark:bg-zinc-900 dark:focus:border-indigo-400 dark:focus:ring-indigo-500/25',
                    'cursor-not-allowed bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-500' => $disabled,
                    'text-zinc-900 dark:text-white' => ! $disabled,
                ])
            >
                <span class="truncate" x-text="selectedLabel" :class="(value === null || value === '') ? 'text-zinc-400 dark:text-zinc-500' : ''"></span>
                <x-ui.icon name="chevron-down" class="shrink-0 text-xs text-zinc-400" />
            </button>

            <div
                x-cloak
                x-show="open"
                x-transition.opacity.duration.150ms
                :style="popupStyle"
                class="fixed z-[60] overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-900"
            >
                @if ($searchable)
                    <div class="border-b border-zinc-200 p-2 dark:border-zinc-800">
                        <div class="relative">
                            <x-ui.icon name="magnifying-glass" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-zinc-400" />
                            <input
                                x-ref="searchInput"
                                x-model="query"
                                type="text"
                                placeholder="{{ __('Search...') }}"
                                class="w-full rounded-md border border-zinc-200 bg-zinc-50 py-1.5 pl-8 pr-3 text-sm text-zinc-900 outline-none focus:border-indigo-500 focus:bg-white dark:border-zinc-700 dark:bg-zinc-800 dark:text-white dark:focus:border-indigo-400"
                            />
                        </div>
                    </div>
                @endif

                <ul role="listbox" class="max-h-56 overflow-y-auto py-1 text-sm">
                    <template x-for="option in filteredOptions" :key="option.value + ':' + option.label">
                        <li>
                            <button
                                type="button"
                                @click="choose(option)"
                                :class="String(option.value) === String(value ?? '') ? 'bg-indigo-50 font-medium text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300' : 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-800'"
                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left transition-colors duration-100"
                            >
                                <span class="truncate" x-text="option.label"></span>
                                <x-ui.icon name="check" x-show="String(option.value) === String(value ?? '')" class="shrink-0 text-xs text-indigo-600 dark:text-indigo-400" />
                            </button>
                        </li>
                    </template>
                    <li x-show="filteredOptions.length === 0" class="px-3 py-4 text-center text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('No matching options') }}
                    </li>
                </ul>
            </div>
        </div>
    @else
        <div class="relative">
            <select id="{{ $fieldId }}" @if ($name) name="{{ $name }}" @endif @disabled($disabled) {{ $attributes->except(['name', 'class', 'searchable', 'placeholder', 'disabled'])->class(['min-h-10 w-full appearance-none rounded-lg border border-zinc-300 bg-white px-3 py-2 pr-9 text-sm text-zinc-900 shadow-xs outline-none transition-colors duration-150 [color-scheme:light] dark:[color-scheme:dark] focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 disabled:cursor-not-allowed disabled:bg-zinc-100 disabled:text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-white dark:focus:border-indigo-400 dark:focus:ring-indigo-500/25 dark:disabled:bg-zinc-800 dark:disabled:text-zinc-500']) }}>{{ $slot }}</select>
            <x-ui.icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-xs text-zinc-400" />
        </div>
    @endif

    @if ($name)
        @error($name)
            <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
