<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Honeypot;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Laravel\Http\Controllers\HoneypotController;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Laravel\Support\Options;
use Symfony\Component\Routing\CompiledRoute;
use WeakMap;

/**
 * The honeypot's decoy URLs on the app's router.
 *
 * register() gives each trap a route of its own, for every method in
 * METHODS, through the firewall middleware to HoneypotController.
 * Without it, a trap would reach the firewall only where the shieldon
 * middleware runs on every request: appended to the "web" group, it runs
 * only for a route that matched, and a trap matches none. The routes
 * have no name, so tools that print the named routes into pages (Ziggy,
 * Wayfinder) never list the traps; they carry MARK among their defaults.
 * Laravel matches paths in their letter case, so where the middleware
 * runs only on the "web" group, /API/... for a trap /api/... is a 404,
 * not a ban.
 *
 * taken() says which of the app's routes, or which of the panel's or
 * the challenge's paths, answer a path, so shieldon:honeypot never
 * makes a trap of one and "check" finds those that became one. A route
 * whose path is parameters only ("{any}", a single-page app's
 * catch-all) and a fallback route do not count: they answer every
 * path, and the trap's own route comes before them.
 */
final readonly class TrapRoutes
{
    /** The route default that marks a trap's route. */
    public const MARK = '_shieldon_trap';

    /**
     * The methods a trap answers: Route::any()'s, and those scanners try
     * besides (WebDAV's, TRACE), which the router would otherwise refuse
     * with a 405 before the firewall sees them.
     */
    public const METHODS = [
        'GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'TRACE', 'CONNECT',
        'PROPFIND', 'PROPPATCH', 'MKCOL', 'COPY', 'MOVE', 'LOCK', 'UNLOCK', 'SEARCH', 'REPORT', 'QUERY',
    ];

    /**
     * The regular expression of each route checked, by route.
     *
     * @var WeakMap<Route, string>
     */
    private WeakMap $regexes;

    public function __construct(private Router $router, private Config $config)
    {
        $this->regexes = new WeakMap;
    }

    public function register(TrapSet $traps): void
    {
        foreach ($traps->traps as $trap) {
            $this->router->match(self::METHODS, $trap->path, HoneypotController::class)
                ->middleware(FirewallMiddleware::class)
                ->defaults(self::MARK, true);
        }
    }

    /**
     * What answers $path besides the traps: route names or URIs, and the
     * panel's or the challenge's path. Empty when nothing does.
     *
     * @return list<string>
     */
    public function taken(string $path): array
    {
        $taken = [];
        $lower = strtolower($path);

        foreach ($this->reserved() as $label => $prefix) {
            if ($lower === $prefix || str_starts_with($lower, $prefix.'/')) {
                $taken[] = $label;
            }
        }

        $request = Request::create($path);
        $decoded = rawurldecode(rtrim($request->getPathInfo(), '/') ?: '/');

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if (self::isTrap($route) || self::answersAnything($route)) {
                continue;
            }

            if (preg_match($this->regex($route), $decoded) === 1) {
                $taken[] = sprintf('route %s', $route->getName() ?? '/'.ltrim($route->uri(), '/'));
            }
        }

        return array_values(array_unique($taken));
    }

    /**
     * The routes registered for the traps, by path.
     *
     * @return list<string>
     */
    public function registered(): array
    {
        $paths = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if (self::isTrap($route)) {
                $paths[] = '/'.ltrim($route->uri(), '/');
            }
        }

        return $paths;
    }

    private static function isTrap(Route $route): bool
    {
        return ($route->defaults[self::MARK] ?? false) === true;
    }

    /**
     * The route's regular expression, compiled once per route.
     */
    private function regex(Route $route): string
    {
        if (! isset($this->regexes[$route])) {
            /** @var CompiledRoute|null $compiled Null until the route has been matched once. */
            $compiled = $route->getCompiled();
            $this->regexes[$route] = ($compiled ?? $route->toSymfonyRoute()->compile())->getRegex();
        }

        return $this->regexes[$route];
    }

    /**
     * Whether $registered (registered()) are the paths of $traps, in any
     * order and letter case.
     *
     * @param  list<string>  $registered
     */
    public static function sameTraps(array $registered, TrapSet $traps): bool
    {
        $registered = array_map('strtolower', $registered);
        $paths = array_map(static fn (Trap $trap): string => $trap->key(), $traps->traps);
        sort($registered);
        sort($paths);

        return $registered === $paths;
    }

    /**
     * A fallback route, or one whose path is parameters only.
     */
    private static function answersAnything(Route $route): bool
    {
        if ($route->isFallback) {
            return true;
        }

        foreach (explode('/', trim($route->uri(), '/')) as $segment) {
            if ($segment !== '' && ! str_contains($segment, '{')) {
                return false;
            }
        }

        return true;
    }

    /**
     * The paths Shieldon itself answers under, in lower case, by label.
     *
     * @return array<string, string>
     */
    private function reserved(): array
    {
        $reserved = [];
        $panel = Options::from($this->config, 'panel');

        if ($panel->bool('enabled', true)) {
            $reserved['the panel'] = '/'.strtolower(trim($panel->string('path', 'shieldon'), '/'));
        }

        $challenge = Options::from($this->config, 'captcha')->section('route')->string('path', 'shieldon/challenge');
        $reserved['the challenge form'] = '/'.strtolower(trim($challenge, '/'));

        return $reserved;
    }
}
