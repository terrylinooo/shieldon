{{--
    The admin panel's shell: it loads the React app built into
    public/vendor/shieldon and hands it its settings as JSON.
--}}
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="data:,">
    <title>{{ __('shieldon::panel.title') }}</title>
    @foreach ($assets->styles() as $style)
        <link rel="stylesheet" href="{{ $style }}" @if ($nonce) nonce="{{ $nonce }}" @endif>
    @endforeach
</head>
<body>
    @if (! $assets->isPublished() || $assets->isStale())
        <div role="alert" style="margin: 1rem; padding: 1rem; border: 2px solid #b45309; border-radius: 0.5rem; font-family: system-ui, sans-serif;">
            <p style="margin: 0 0 0.5rem;">{{ __($assets->isPublished() ? 'shieldon::panel.stale_assets' : 'shieldon::panel.missing_assets') }}</p>
            <code>php artisan vendor:publish --tag=shieldon-assets --force</code>
        </div>
    @endif
    <div id="shieldon-panel">
        <p style="margin: 1rem; font-family: system-ui, sans-serif;">{{ __('shieldon::panel.loading') }}</p>
    </div>
    <noscript><p style="margin: 1rem; font-family: system-ui, sans-serif;">{{ __('shieldon::panel.noscript') }}</p></noscript>
    <script type="application/json" id="shieldon-panel-config">@json($config)</script>
    @if ($script = $assets->script())
        <script type="module" src="{{ $script }}" @if ($nonce) nonce="{{ $nonce }}" @endif></script>
    @endif
</body>
</html>
