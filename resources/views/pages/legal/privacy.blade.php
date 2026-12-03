<x-layouts::auth :title="__('Privacy Policy')">
    <div class="mx-auto flex max-w-2xl flex-col gap-4 text-sm text-zinc-700 dark:text-zinc-300">
        <x-ui.heading size="xl" level="1">{{ __('Privacy Policy') }}</x-ui.heading>
        <p>{{ __('Hub stores only the workspace, client, purchase, payment, and email delivery records needed to operate payment tracking and send reminders on your behalf.') }}</p>
        <p>{{ __('You can export a copy of your workspace data or permanently delete your account and all associated workspace records at any time from Settings → Data.') }}</p>
        <p><a href="{{ route('home') }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Back to Hub') }}</a></p>
    </div>
</x-layouts::auth>
