{{--
    Shared frame of the Shieldon pages. Publish with
    php artisan vendor:publish --tag=shieldon-views
    and edit the copies in resources/views/vendor/shieldon.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="data:,">
    <title>@yield('title')</title>
    <style @if ($nonce) nonce="{{ $nonce }}" @endif>
        :root {
            --bg: #f1f5f9; --card: #ffffff; --text: #0f172a; --muted: #475569;
            --border: #cbd5e1; --accent: #1d4ed8; --accent-text: #ffffff;
            --error-bg: #fef2f2; --error-text: #991b1b; --focus: #f59e0b;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0b1120; --card: #111827; --text: #e5e7eb; --muted: #9ca3af;
                --border: #374151; --accent: #93c5fd; --accent-text: #0b1120;
                --error-bg: #450a0a; --error-text: #fecaca; --focus: #fbbf24;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            padding: 1.5rem; background: var(--bg); color: var(--text);
            font: 1rem/1.6 system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", "PingFang TC", "Microsoft JhengHei", sans-serif;
        }
        main {
            width: 100%; max-width: 32rem; padding: 2rem; border: 1px solid var(--border);
            border-radius: 0.75rem; background: var(--card);
        }
        h1 { margin: 0 0 0.75rem; font-size: 1.5rem; line-height: 1.3; }
        p { margin: 0 0 1rem; }
        .muted { color: var(--muted); font-size: 0.9375rem; }
        a { color: var(--accent); text-underline-offset: 0.15em; }
        a:focus-visible, button:focus-visible, input:focus-visible {
            outline: 3px solid var(--focus); outline-offset: 2px;
        }
        .error {
            padding: 0.75rem 1rem; border-radius: 0.5rem;
            background: var(--error-bg); color: var(--error-text);
        }
        form { margin: 1.5rem 0 1rem; }
        label { display: block; margin: 0.75rem 0 0.25rem; font-weight: 600; }
        input[type="text"] {
            width: 100%; max-width: 16rem; padding: 0.5rem 0.75rem; font: inherit; letter-spacing: 0.15em;
            color: var(--text); background: var(--card); border: 1px solid var(--muted); border-radius: 0.375rem;
        }
        .shieldon-image-captcha img {
            display: block; max-width: 100%; height: auto; border: 1px solid var(--border); border-radius: 0.375rem;
        }
        .button {
            display: inline-block; margin-top: 1rem; padding: 0.625rem 1.25rem; border: 0; border-radius: 0.375rem;
            font: inherit; font-weight: 600; text-decoration: none; cursor: pointer;
            background: var(--accent); color: var(--accent-text);
        }
        .button:disabled { opacity: 0.6; cursor: progress; }
        code { font-size: 0.875rem; }
        @stack('styles')
    </style>
</head>
<body>
    <main>
        @yield('content')

        @if ($wait)
            <p class="muted">{{ __('shieldon::pages.wait', ['time' => $wait]) }}</p>
        @endif

        @if ($contactUrl)
            <p class="muted">
                {{ __('shieldon::pages.contact') }}
                <a href="{{ $contactUrl }}">{{ __('shieldon::pages.contact_link') }}</a>
            </p>
        @endif

        @if ($reason)
            <p class="muted">{{ __('shieldon::pages.reason') }} <code dir="ltr">{{ $reason }}</code></p>
        @endif
    </main>
</body>
</html>
