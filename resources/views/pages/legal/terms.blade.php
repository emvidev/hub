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
<x-layouts::public :title="__('Terms of Service')">
    <div>
        <x-ui.heading size="xl" level="1">{{ __('Terms of Service') }}</x-ui.heading>
        @if ($lastUpdated)
            <p class="mt-1.5 text-xs text-ink-muted">{{ __('Last updated: :date', ['date' => $lastUpdated]) }}</p>
        @endif
    </div>

    <article class="space-y-4 text-sm leading-relaxed text-ink sm:text-base [&_blockquote]:rounded-xl [&_blockquote]:border [&_blockquote]:border-border-subtle [&_blockquote]:bg-surface-subtle [&_blockquote]:px-4 [&_blockquote]:py-3 [&_blockquote]:text-xs [&_blockquote]:text-ink-muted [&_h2]:pt-4 [&_h2]:text-lg [&_h2]:font-semibold [&_h2]:tracking-tight [&_h2]:text-ink [&_ol]:list-decimal [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_p]:text-ink-muted [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_a]:font-medium [&_a]:text-ink [&_a]:underline [&_a]:decoration-border-subtle [&_a]:underline-offset-4 hover:[&_a]:decoration-ink">
        {!! $bodyHtml !!}
    </article>

    <p class="pt-2 text-sm">
        <a href="{{ route('home') }}" class="font-medium text-ink underline decoration-border-subtle underline-offset-4 hover:decoration-ink">{{ __('Back to Hub') }}</a>
    </p>
</x-layouts::public>
