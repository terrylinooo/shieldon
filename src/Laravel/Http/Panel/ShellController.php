<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Shieldon\Core\Branding\Logo;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\TextDirection;

/**
 * GET shieldon.panel.shell: the Blade page that loads the panel's SPA,
 * and shieldon.panel.login, the same page for guests, which holds nothing
 * but the app's name and Shieldon's own logo.
 *
 * The SPA reads its settings from a JSON script element, not an inline
 * script, and the shell has no style attributes, so a
 * Content-Security-Policy without 'unsafe-inline' allows it. Its headers
 * keep it out of caches and search engines; PanelHeaders keeps it out of
 * frames.
 */
final readonly class ShellController
{
    public function __construct(
        private ViewFactory $views,
        private PanelAssets $assets,
        private UrlGenerator $urls,
        private Translator $translator,
        private Vite $vite,
        private PanelLogo $logo,
        private Config $config,
        private PanelAuth $auth,
    ) {}

    public function __invoke(Request $request): Response
    {
        $base = rtrim((string) parse_url($this->urls->route('shieldon.panel.shell'), PHP_URL_PATH), '/');
        $locale = $this->translator->getLocale();
        /** @var view-string $view Registered by the service provider, which static analysis does not boot. */
        $view = 'shieldon::panel';

        // PanelAssets reads the manifest on every call: call each once.
        $script = $this->assets->script();
        $problem = match (true) {
            $script === null => 'missing_assets',
            $this->assets->isStale() => 'stale_assets',
            default => null,
        };

        return new Response($this->views->make($view, [
            'locale' => str_replace('_', '-', $locale),
            // Until the app runs, which sets both for the language picked.
            'dir' => TextDirection::of($locale)->value,
            'nonce' => $this->vite->cspNonce(),
            'script' => $script,
            'styles' => $this->assets->styles(),
            'vectorIcon' => $this->assets->vectorIcon(),
            'icon' => $this->assets->icon(),
            'touchIcon' => $this->assets->touchIcon(),
            'problem' => $problem,
            'config' => [
                'basePath' => $base === '' ? '/' : $base,
                'apiPath' => $base.'/api',
                'csrfToken' => $request->hasSession() ? $request->session()->token() : null,
                'locale' => $locale,
                'appName' => $this->appName(),
                'logo' => $this->auth->actor($request) === null
                    ? ['url' => null, 'custom' => false, 'max_bytes' => Logo::MAX_BYTES]
                    : $this->logo->state(),
                'auth' => $this->auth->mode()->value,
            ],
        ])->render(), 200, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /**
     * The logo's alt text: the app's name, which a custom logo shows.
     */
    private function appName(): string
    {
        $name = $this->config->get('app.name');

        return is_string($name) && trim($name) !== '' ? $name : 'Shieldon';
    }
}
