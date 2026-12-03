@props([
    'code' => '500',
    'title' => 'Error',
    'heading' => '',
    'description' => null,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
    <title>{{ $title }} - {{ config('app.name', 'Hub') }}</title>
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('hub-theme') || 'system';
                var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                if (dark) document.documentElement.classList.add('dark');
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            --canvas: #f8f8f6;
            --surface: #ffffff;
            --border: #e4e4df;
            --ink: #0d0e12;
            --muted: #52555d;
            --accent: #18181b;
            --accent-hover: #27272a;
            --accent-fg: #ffffff;
        }
        html.dark {
            --canvas: #0d0e12;
            --surface: #16181d;
            --border: #22252c;
            --ink: #f8f8f6;
            --muted: #9d9d94;
            --accent: #f8f8f6;
            --accent-hover: #e4e4df;
            --accent-fg: #0d0e12;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: var(--canvas);
            color: var(--ink);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 420px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 28px 24px;
            text-align: center;
            box-shadow: 0 1px 2px 0 rgb(13 14 18 / 0.04);
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 700;
            font-size: 16px;
            color: var(--ink);
            text-decoration: none;
            margin-bottom: 20px;
        }
        .code {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 9999px;
            border: 1px solid var(--border);
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
            font-variant-numeric: tabular-nums;
            margin-bottom: 12px;
        }
        h1 {
            margin: 0;
            font-size: 20px;
            line-height: 1.3;
            font-weight: 600;
            letter-spacing: -0.015em;
        }
        p {
            margin: 8px 0 0;
            font-size: 14px;
            line-height: 1.5;
            color: var(--muted);
        }
        .actions {
            margin-top: 22px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            justify-content: center;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 16px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary {
            background: var(--accent);
            color: var(--accent-fg);
        }
        .btn-primary:hover { background: var(--accent-hover); }
        .btn-outline {
            background: var(--surface);
            color: var(--ink);
            border-color: var(--border);
        }
    </style>
</head>
<body>
    <main class="card">
        <div class="brand">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <rect width="24" height="24" rx="6" fill="currentColor" opacity="0.1" />
                <path d="M7 7l10 10M17 7L7 17" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" />
                <circle cx="7" cy="7" r="2" fill="currentColor" />
                <circle cx="17" cy="7" r="2" fill="currentColor" />
                <circle cx="7" cy="17" r="2" fill="currentColor" />
                <circle cx="17" cy="17" r="2" fill="currentColor" />
            </svg>
            <span>{{ config('app.name', 'Hub') }}</span>
        </div>

        <div><span class="code">{{ $code }}</span></div>
        <h1>{{ $heading }}</h1>
        @if ($description)
            <p>{{ $description }}</p>
        @endif

        @if (isset($actions) && $actions->isNotEmpty())
            <div class="actions">
                {{ $actions }}
            </div>
        @endif
    </main>
</body>
</html>
