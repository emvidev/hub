@php
    $raw = file_get_contents(resource_path('legal/terms.md')) ?: '';
    $lines = preg_split('/\r\n|\r|\n/', trim($raw)) ?: [];
    $lastUpdated = null;
    if (isset($lines[0]) && str_starts_with($lines[0], 'Last updated:')) {
        $lastUpdated = trim(substr($lines[0], strlen('Last updated:')));
        array_shift($lines);
    }
    $bodyHtml = \Illuminate\Support\Str::markdown(implode("\n", $lines), [
        'html_input' => 'escape',
        'allow_unsafe_links' => false,
    ]);
@endphp
<x-layouts::auth :title="__('Terms of Service')">
    <div class="mx-auto flex max-w-2xl flex-col gap-4 text-sm text-ink-muted">
        <div>
            <x-ui.heading size="xl" level="1">{{ __('Terms of Service') }}</x-ui.heading>
            @if ($lastUpdated)
                <p class="mt-1 text-xs text-ink-muted">{{ __('Last updated: :date', ['date' => $lastUpdated]) }}</p>
            @endif
        </div>
        <div class="space-y-4 leading-relaxed text-ink [&_blockquote]:rounded-xl [&_blockquote]:border [&_blockquote]:border-border-subtle [&_blockquote]:bg-surface-subtle [&_blockquote]:px-4 [&_blockquote]:py-3 [&_blockquote]:text-xs [&_blockquote]:text-ink-muted">
            {!! $bodyHtml !!}
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <a href="{{ route('home') }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">{{ __('Back to Hub') }}</a>
            <a href="{{ route('about') }}" class="font-medium text-ink-muted underline decoration-border-subtle underline-offset-4 hover:text-ink hover:decoration-ink">{{ __('About Hub') }}</a>
        </div>
    </div>
</x-layouts::auth>
