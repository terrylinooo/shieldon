<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET shieldon.panel.shell: the Blade page that loads the panel's SPA.
 *
 * The SPA reads its settings from a JSON script element, not an inline
 * script, so a Content-Security-Policy without 'unsafe-inline' allows it.
 */
final readonly class ShellController
{
    public function __construct(
        private ViewFactory $views,
        private PanelAssets $assets,
        private UrlGenerator $urls,
        private Translator $translator,
        private Vite $vite,
    ) {}

    public function __invoke(Request $request): Response
    {
        $base = rtrim((string) parse_url($this->urls->route('shieldon.panel.shell'), PHP_URL_PATH), '/');
        $locale = $this->translator->getLocale();
        /** @var view-string $view Registered by the service provider, which static analysis does not boot. */
        $view = 'shieldon::panel';

        return new Response($this->views->make($view, [
            'locale' => str_replace('_', '-', $locale),
            'nonce' => $this->vite->cspNonce(),
            'assets' => $this->assets,
            'config' => [
                'basePath' => $base === '' ? '/' : $base,
                'apiPath' => $base.'/api',
                'csrfToken' => $request->hasSession() ? $request->session()->token() : null,
                'locale' => $locale,
            ],
        ])->render(), 200, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
