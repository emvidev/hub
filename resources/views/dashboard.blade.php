<x-layouts::app :title="__('Dashboard')">
    <div class="mx-auto flex w-full max-w-6xl flex-col gap-8 p-6 lg:p-10">
        <header class="flex flex-col gap-2">
            <x-ui.text class="text-sm font-medium text-zinc-500">{{ __('Your workspace') }}</x-ui.text>
            <x-ui.heading size="xl">{{ __('Welcome to Hub, :name', ['name' => auth()->user()->name]) }}</x-ui.heading>
            <x-ui.text>{{ __('A clear place to keep up with your clients, purchases, and payments.') }}</x-ui.text>
        </header>

        <section class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900 sm:p-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex max-w-xl flex-col gap-3">
                    <x-ui.badge color="blue" class="w-fit">{{ __('Getting started') }}</x-ui.badge>
                    <x-ui.heading size="lg">{{ __('Start with your clients') }}</x-ui.heading>
                    <x-ui.text>{{ __('Add the people and businesses you work with. You can keep their contact details here and connect purchases as you build out your Hub workspace.') }}</x-ui.text>
                </div>
                <x-ui.button variant="primary" icon="users" :href="route('clients.index')" wire:navigate>{{ __('Open clients') }}</x-ui.button>
            </div>
        </section>
    </div>
</x-layouts::app>
