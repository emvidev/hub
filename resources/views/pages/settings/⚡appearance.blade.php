<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Appearance settings')] class extends Component
{
    //
}; ?>

<section class="w-full">
    <x-ui.heading level="2" class="sr-only">{{ __('Appearance settings') }}</x-ui.heading>

    <x-pages::settings.layout :heading="__('Appearance')" :subheading="__('Update the appearance settings for your account')">
        <div
            x-data="{
                theme: localStorage.getItem('hub-theme') || 'system',
                setTheme(next) {
                    this.theme = next;
                    localStorage.setItem('hub-theme', next);
                    window.hubApplyTheme();
                }
            }"
            class="inline-flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-800"
            role="radiogroup"
            aria-label="{{ __('Theme preference') }}"
        >
            @foreach ([['light', 'sun', 'Light'], ['dark', 'moon', 'Dark'], ['system', 'desktop', 'System']] as [$value, $icon, $label])
                <button
                    type="button"
                    @click="setTheme('{{ $value }}')"
                    :aria-checked="theme === '{{ $value }}'"
                    :class="theme === '{{ $value }}'
                        ? 'bg-white text-zinc-950 shadow-xs dark:bg-zinc-900 dark:text-white'
                        : 'text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-white'"
                    class="inline-flex items-center gap-2 rounded-md px-3.5 py-2 text-sm font-medium transition-colors duration-150"
                    role="radio"
                >
                    <x-ui.icon :name="$icon" />
                    <span>{{ __($label) }}</span>
                </button>
            @endforeach
        </div>
    </x-pages::settings.layout>
</section>
