@php
    $googleEnabled = \App\Http\Controllers\SocialAuthController::isProviderConfigured(\App\Models\SocialAccount::PROVIDER_GOOGLE);
    $appleEnabled = \App\Http\Controllers\SocialAuthController::isProviderConfigured(\App\Models\SocialAccount::PROVIDER_APPLE);
@endphp

@if ($googleEnabled || $appleEnabled)
    <div class="flex flex-col gap-2.5">
        @if ($googleEnabled)
            <a
                href="{{ route('auth.social.redirect', 'google') }}"
                class="flex min-h-11 w-full items-center justify-center gap-2.5 rounded-xl border border-zinc-300 bg-white px-4 py-2.5 text-sm font-medium text-zinc-900 shadow-xs transition-colors hover:bg-zinc-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-canvas"
            >
                <svg class="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z" />
                    <path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.1.74-2.51 1.18-4.22 1.18-3.24 0-5.99-2.19-6.97-5.14H1.03v3.14C3.04 21.17 7.21 24 12 24z" />
                    <path fill="#FBBC05" d="M5.03 14.03c-.25-.74-.39-1.54-.39-2.36s.14-1.62.39-2.36V6.17H1.03C.37 7.49 0 8.97 0 11.67s.37 4.18 1.03 5.5l4-3.14z" />
                    <path fill="#EA4335" d="M12 4.75c1.8 0 3.41.62 4.68 1.84l3.51-3.51C18.07 1.19 15.3 0 12 0 7.21 0 3.04 2.83 1.03 6.83l4 3.14c.98-2.95 3.73-5.22 6.97-5.22z" />
                </svg>
                <span>{{ __('Continue with Google') }}</span>
            </a>
        @endif

        @if ($appleEnabled)
            <a
                href="{{ route('auth.social.redirect', 'apple') }}"
                class="flex min-h-11 w-full items-center justify-center gap-2.5 rounded-xl bg-zinc-950 px-4 py-2.5 text-sm font-medium text-white shadow-xs transition-colors hover:bg-zinc-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-canvas dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100"
            >
                <svg class="size-4 shrink-0 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.71-1.517 0-1.9-.88-3.63-.88-1.698 0-2.302.91-3.67.91-1.377 0-2.332-1.26-3.428-2.8-1.287-1.82-2.323-4.63-2.323-7.28 0-4.28 2.797-6.55 5.552-6.55 1.448 0 2.675.95 3.6.95.865 0 2.222-1.01 3.902-1.01.613 0 2.886.06 4.374 2.19-.13.09-2.383 1.37-2.383 4.19 0 3.26 2.854 4.42 2.955 4.45z" />
                </svg>
                <span>{{ __('Continue with Apple') }}</span>
            </a>
        @endif
    </div>

    <div class="relative flex items-center py-0.5">
        <div class="grow border-t border-border-subtle"></div>
        <span class="mx-3 shrink-0 text-xs font-medium text-ink-muted">{{ __('or') }}</span>
        <div class="grow border-t border-border-subtle"></div>
    </div>
@endif
