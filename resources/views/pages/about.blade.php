@php
    $raw = file_get_contents(resource_path('content/about.md')) ?: '';
    $lines = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
    $lastUpdated = null;
    if (isset($lines[0]) && str_starts_with($lines[0], 'Last updated:')) {
        $lastUpdated = trim(substr($lines[0], strlen('Last updated:')));
        array_shift($lines);
    }

    $freeLimits = config('plans.free', []);
    $supportEmail = config('hub.support_email');
    $feedbackLine = auth()->check()
        ? __('Signed in? Use **Send feedback** in the app or visit [My feedback](:url).', ['url' => route('feedback.index')])
        : __('Sign in to report a bug or request a feature from the app.');

    $markdown = strtr(implode("\n", $lines), [
        ':clients' => (string) ($freeLimits['clients'] ?? 25),
        ':catalog' => (string) ($freeLimits['catalog_items'] ?? 25),
        ':purchases' => (string) ($freeLimits['active_purchases'] ?? 50),
        ':privacy_url' => route('privacy'),
        ':feedback_line' => $feedbackLine,
    ]);

    if (is_string($supportEmail) && $supportEmail !== '') {
        $markdown .= "\n\n## ".__('Contact')."\n\n".__('Questions? Reach us at [:email](mailto::email).', ['email' => $supportEmail]);
    }

    $bodyHtml = \Illuminate\Support\Str::markdown($markdown, [
        'html_input' => 'escape',
        'allow_unsafe_links' => false,
    ]);

    $metaDescription = __('Hub helps freelancers and small service businesses track what clients owe, send polite payment reminders, and mark payments received.');
@endphp
@push('head')
    <meta name="description" content="{{ $metaDescription }}" />
    <meta property="og:title" content="{{ __('About Hub') }} - {{ config('app.name', 'Hub') }}" />
    <meta property="og:description" content="{{ $metaDescription }}" />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="{{ route('about') }}" />
    <link rel="canonical" href="{{ route('about') }}" />
@endpush

<x-layouts::public :title="__('About Hub')">
    <div>
        <x-ui.heading size="xl" level="1">{{ __('About Hub') }}</x-ui.heading>
        @if ($lastUpdated)
            <p class="mt-1.5 text-xs text-ink-muted">{{ __('Last updated: :date', ['date' => $lastUpdated]) }}</p>
        @endif
    </div>

    <article class="space-y-4 text-sm leading-relaxed text-ink sm:text-base [&_h2]:pt-4 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-ink [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_p]:text-ink-muted [&_a]:font-medium [&_a]:text-ink [&_a]:underline [&_a]:decoration-border-subtle [&_a]:underline-offset-4 hover:[&_a]:decoration-ink">
        {!! $bodyHtml !!}
    </article>
</x-layouts::public>
