<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $color }}">
    <title>{{ __('You are offline') }} · {{ $name }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { color-scheme: light dark; --brand: {{ $color }}; --bg: {{ $background }}; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100svh; display: grid; place-items: center; padding: 24px;
            font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            background: var(--bg); color: #1c1c1a; }
        main { width: 100%; max-width: 420px; background: #fff; border-radius: 28px; padding: 32px 28px;
            text-align: center; box-shadow: 0 1px 2px rgb(0 0 0 / .04), 0 12px 32px rgb(0 0 0 / .06); }
        .icon { width: 64px; height: 64px; margin: 0 auto 20px; border-radius: 999px; display: grid;
            place-items: center; background: color-mix(in oklab, var(--brand) 14%, transparent); color: var(--brand); }
        h1 { margin: 0 0 8px; font-size: 22px; }
        p { margin: 0 0 24px; line-height: 1.5; color: #62625d; }
        button { appearance: none; border: 0; border-radius: 999px; padding: 12px 24px; font: inherit;
            font-weight: 600; background: var(--brand); color: #fff; cursor: pointer; min-height: 44px; }
        button:focus-visible { outline: 3px solid color-mix(in oklab, var(--brand) 45%, transparent); outline-offset: 2px; }
        small { display: block; margin-top: 20px; color: #8a8a84; }
        @media (prefers-color-scheme: dark) {
            body { background: #141414; color: #f3f3f0; }
            main { background: #1e1e1e; box-shadow: none; }
            p { color: #b3b3ad; }
        }
    </style>
</head>
<body>
<main>
    <div class="icon" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h.01"/><path d="M8.5 16.43a5 5 0 0 1 7 0"/><path d="M5 12.86a10 10 0 0 1 5.17-2.69"/><path d="M19 12.86a10 10 0 0 0-2-1.5"/><path d="M2 8.82a15 15 0 0 1 4.17-2.65"/><path d="M10.66 5c4.01-.36 8.14.9 11.34 3.76"/><path d="m2 2 20 20"/></svg>
    </div>
    <h1>{{ __('You are offline') }}</h1>
    <p>{{ __('This page needs an internet connection. Check your Wi-Fi or mobile data; the page opens again by itself when you are back online.') }}</p>
    <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
    <small>{{ $name }}</small>
</main>
<script>
    window.addEventListener('online', function () { location.reload(); });
</script>
</body>
</html>
