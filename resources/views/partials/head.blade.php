<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
@if ($noindex ?? false)
    <meta name="robots" content="noindex, nofollow" />
@endif
@stack('head')

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Hub') : config('app.name', 'Hub') }}
</title>

<link rel="icon" href="/favicon.ico?v=2" sizes="any">
<link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])

<script>
    window.hubApplyTheme = () => {
        const theme = localStorage.getItem('hub-theme') || 'system';
        const dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        if (document.documentElement.classList.contains('dark') !== dark) {
            document.documentElement.classList.toggle('dark', dark);
        }
    };

    window.hubApplyTheme();

    if (! window.__hubThemeListenersBound) {
        window.__hubThemeListenersBound = true;
        new MutationObserver(window.hubApplyTheme).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['class'],
        });
        document.addEventListener('livewire:navigated', window.hubApplyTheme);
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', window.hubApplyTheme);
    }
</script>
