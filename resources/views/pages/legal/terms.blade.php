<x-layouts::auth :title="__('Terms of Service')">
    <div class="mx-auto flex max-w-2xl flex-col gap-4 text-sm text-zinc-700 dark:text-zinc-300">
        <x-ui.heading size="xl" level="1">{{ __('Terms of Service') }}</x-ui.heading>
        <p>{{ __('These Terms of Service govern your use of Hub. By creating an account or workspace, you agree to use the service lawfully and maintain accurate billing and contact information.') }}</p>
        <p>{{ __('You retain ownership of all client, catalog, purchase, and payment data you record in your workspace and may export or delete your data at any time from Settings.') }}</p>
        <p><a href="{{ route('home') }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Back to Hub') }}</a></p>
    </div>
</x-layouts::auth>
