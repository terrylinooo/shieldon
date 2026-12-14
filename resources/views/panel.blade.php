{{--
    The admin panel's shell: it loads the React app built into
    public/vendor/shieldon and hands it its settings as JSON.

    The few styles of the notes shown before the app runs are in a style
    element with the CSP nonce, not in style attributes, so a policy
    without 'unsafe-inline' for styles keeps them.

    The panel is light only: color-scheme is "light", and nothing here
    puts a dark class on the root element, so a dark system does not flash a dark
    page or dark native controls before the app loads.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $icon }}">
    <link rel="icon" type="image/svg+xml" sizes="any" href="{{ $vectorIcon }}">
    <link rel="apple-touch-icon" href="{{ $touchIcon }}">
    <title>{{ __('shieldon::panel.title') }}</title>
    <style @if ($nonce) nonce="{{ $nonce }}" @endif>
        :root { color-scheme: light; }
        .shieldon-shell-note { margin: 1rem; font-family: system-ui, sans-serif; }
        .shieldon-shell-alert { padding: 1rem; border: 2px solid #b45309; border-radius: 0.5rem; }
        .shieldon-shell-alert p { margin: 0 0 0.5rem; }
    </style>
    @foreach ($styles as $style)
        <link rel="stylesheet" href="{{ $style }}" @if ($nonce) nonce="{{ $nonce }}" @endif>
    @endforeach
</head>
<body>
    @if ($problem !== null)
        <div role="alert" class="shieldon-shell-note shieldon-shell-alert">
            <p>{{ __('shieldon::panel.'.$problem) }}</p>
            <code dir="ltr">php artisan vendor:publish --tag=shieldon-assets --force</code>
        </div>
    @endif
    <div id="shieldon-panel">
        <p class="shieldon-shell-note">{{ __('shieldon::panel.loading') }}</p>
    </div>
    <noscript><p class="shieldon-shell-note">{{ __('shieldon::panel.noscript') }}</p></noscript>
    <script type="application/json" id="shieldon-panel-config">@json($config)</script>
    @if ($script !== null)
        <script type="module" src="{{ $script }}" @if ($nonce) nonce="{{ $nonce }}" @endif></script>
    @endif
</body>
</html>
