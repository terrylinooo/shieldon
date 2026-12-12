<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Api;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Routing\Router;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\ApiStatus;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Throwable;

/**
 * Where the REST API is and whether it is there: what the System page
 * and the panel's API docs show. Nothing here is a secret.
 */
final readonly class ApiEndpoint
{
    public function __construct(private Application $app, private Config $config, private UrlGenerator $urls) {}

    /**
     * With cached routes the cache decides, as it was when it was made,
     * so the route itself is asked; an API without one is never called
     * available.
     */
    public function status(): ApiStatus
    {
        if ($this->gateMode()) {
            return ApiStatus::Gate;
        }

        $enabled = (bool) $this->config->get('shieldon.api.enabled', true);

        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            if ($this->app->make(Router::class)->has('shieldon.api.v1.key')) {
                return ApiStatus::Available;
            }

            return $enabled ? ApiStatus::NotRouted : ApiStatus::Disabled;
        }

        return $enabled ? ApiStatus::Available : ApiStatus::Disabled;
    }

    /**
     * The API's absolute base URL: the panel's own, on its domain if it
     * has one, with /api/v1 after it. Given even when the API is off, as
     * where it will be.
     */
    public function url(): string
    {
        return rtrim($this->urls->route('shieldon.panel.shell'), '/').'/api/v1';
    }

    private function gateMode(): bool
    {
        try {
            return PanelAuth::modeOf($this->config) === PanelAuthMode::Gate;
        } catch (Throwable) {
            // A bad shieldon.panel.auth: the System page's checks say so.
            return false;
        }
    }
}
