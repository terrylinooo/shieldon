<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Probes;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Honeypot\TrapRoutes;
use Throwable;
use WeakMap;

/**
 * The app's routes, asked so the scanner probes never take a path the
 * app serves: a route that matches the visitor's scheme, host, path and
 * method answers it, and so does a path routed for other methods only (a
 * 405 is the app's answer, not a probe's).
 *
 * Three kinds of route are told apart (kindOf()):
 *
 * - CATCH_ALL: a fallback route, a honeypot trap's, and a route without
 *   a fixed segment whose parameter takes a "/" ("/{any}" with
 *   where('any', '.*'), a single-page app's or a CMS's catch-all). They
 *   answer any path, so they never make one the app's.
 * - LOOKUP: a route that serves a path only if it has something there:
 *   one of parameters only, each within one segment ("/{user}/{repo}",
 *   "/{slug}"), or one with a fixed segment and a parameter that takes
 *   "/" ("/storage/{path}" serving the local disk, "/docs/{path}"). It
 *   answers the path unless it answered this request 404 (unserved()): a
 *   page "/backup" a CMS serves from its "/{slug}" route, a file
 *   "/storage/exports/data.sql" that exists, stay the app's; a "/backup"
 *   it has no page for is a probe.
 * - ROUTE: any other, which has a fixed segment and parameters within
 *   one segment, or is the root. It answers.
 *
 * Routes are compared with Route::matches() in the order the router
 * tries them, the fallback last, as RouteCollection::match() does, but
 * without binding the route: the router's match() binds the route it
 * finds to the request it was given, which would overwrite the
 * parameters of the route of the request in flight, the same object.
 * Cached routes (route:cache) are compared the same way.
 *
 * Built from the visitor alone, with the scheme and host the app sees
 * (Visitor::$scheme, $host: a trusted proxy's forwarded ones), not from
 * the request in flight, so it answers the panel's tester as it answers a
 * request, and a long-running worker (Octane) never reads a request of
 * the past. A path the router cannot place (its host is not valid, say)
 * is not the app's. The answers are kept for MEMORY paths per instance.
 */
final class RouterPaths implements AppRoutes
{
    public const MEMORY = 256;

    public const ROUTE = 'route';

    public const LOOKUP = 'lookup';

    public const CATCH_ALL = 'catch_all';

    /**
     * The verbs a route may answer besides the visitor's, for a 405.
     */
    private const VERBS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /**
     * Paths a parameter taking "/" would match some part of (takesSlash()).
     */
    private const SLASHED = 'a/b a/b/c a-1/b_2.html 1/2 A/B.HTML x/y.php x/y.json a/b.sql a/b.tar.gz /index.html a/ /a .well-known/x ~u/%20/@x:y';

    /**
     * @var array<string, string|null>
     */
    private array $memory = [];

    /**
     * The requests whose route of parameters answered 404, by key().
     *
     * @var array<string, true>
     */
    private array $unserved = [];

    /**
     * kindOf() of each route asked, for as long as the route lives.
     *
     * @var WeakMap<Route, string>|null
     */
    private static ?WeakMap $kinds = null;

    public function __construct(private readonly Router $router) {}

    public function answering(Visitor $visitor): ?string
    {
        [$scheme, $host] = self::origin($visitor);
        $key = self::key($visitor->method, $scheme, $host, $visitor->path);

        if (array_key_exists($key, $this->memory)) {
            $route = $this->memory[$key];
        } else {
            if (count($this->memory) >= self::MEMORY) {
                $this->memory = [];
            }

            $route = $this->memory[$key] = $this->match($visitor, $scheme, $host);
        }

        return $route === null || isset($this->unserved[$key]) ? null : $route;
    }

    /**
     * Run $run while the route of parameters that answered $request 404
     * is taken not to answer its path (see the class).
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     */
    public function unserved(Request $request, Closure $run): mixed
    {
        try {
            $key = self::key($request->getMethod(), $request->getScheme(), $request->getHost(), $request->getPathInfo());
        } catch (Throwable) {
            // A host the router cannot read: no route of the app serves it anyway.
            return $run();
        }

        $this->unserved[$key] = true;

        try {
            return $run();
        } finally {
            unset($this->unserved[$key]);
        }
    }

    /**
     * The route the router would pick for the visitor's method, a
     * fallback or a catch-all included; null for none (a 404 or a 405).
     */
    public function routeOf(Visitor $visitor): ?Route
    {
        [$scheme, $host] = self::origin($visitor);

        try {
            $request = Request::create($scheme.'://'.$host.$visitor->path, $visitor->method);

            return self::first($this->router->getRoutes()->get($request->getMethod()), $request, true);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Which kind of route $route is: CATCH_ALL, LOOKUP or ROUTE (see the class).
     */
    public static function kindOf(Route $route): string
    {
        self::$kinds ??= new WeakMap;

        return self::$kinds[$route] ??= self::kindOfRoute($route);
    }

    private static function kindOfRoute(Route $route): string
    {
        if ($route->isFallback || ($route->defaults[TrapRoutes::MARK] ?? false) === true) {
            return self::CATCH_ALL;
        }

        $uri = trim($route->uri(), '/');

        if ($uri === '') {
            return self::ROUTE;
        }

        $fixed = array_filter(explode('/', $uri), static fn (string $segment): bool => ! str_contains($segment, '{')) !== [];
        $slash = false;

        foreach ($route->parameterNames() as $name) {
            $where = $route->wheres[$name] ?? null;
            $slash = $slash || (is_string($where) && self::takesSlash($where));
        }

        return match (true) {
            ! $fixed && $slash => self::CATCH_ALL,
            ! $fixed || $slash => self::LOOKUP,
            default => self::ROUTE,
        };
    }

    /**
     * Whether a parameter's pattern can take a "/": any substring of
     * SLASHED it matches has one. That finds ".*", ".+", "[^?]+",
     * ".+\.html", "[\w/.-]+" and the like; a pattern only an odd path
     * would show (one with a "/" after 40 characters, say) is read as
     * taking none.
     */
    private static function takesSlash(string $where): bool
    {
        if (@preg_match_all('{(?=((?:'.$where.')))}u', self::SLASHED, $found) === false) {
            return false;
        }

        foreach ($found[1] as $match) {
            if (str_contains($match, '/')) {
                return true;
            }
        }

        return false;
    }

    private function match(Visitor $visitor, string $scheme, string $host): ?string
    {
        try {
            $request = Request::create($scheme.'://'.$host.$visitor->path, $visitor->method);
            $routes = $this->router->getRoutes();
            $route = self::first($routes->get($request->getMethod()), $request, true);

            if ($route !== null) {
                return self::kindOf($route) === self::CATCH_ALL ? null : self::nameOf($route);
            }

            foreach (array_diff(self::VERBS, [$request->getMethod()]) as $verb) {
                $other = self::first($routes->get($verb), $request, false);

                if ($other !== null && self::kindOf($other) !== self::CATCH_ALL) {
                    return sprintf('a route of %s for other methods', $visitor->routerPath);
                }
            }
        } catch (Throwable) {
            // A host or path the router cannot read: not the app's.
        }

        return null;
    }

    /**
     * The route the router would pick among $routes, without binding it.
     *
     * @param  array<array-key, Route>  $routes
     */
    private static function first(array $routes, Request $request, bool $includingMethod): ?Route
    {
        $fallback = null;

        foreach ($routes as $route) {
            if ($route->matches($request, $includingMethod)) {
                if (! $route->isFallback) {
                    return $route;
                }

                $fallback ??= $route;
            }
        }

        return $fallback;
    }

    /**
     * The route's name, or its URI where it has none (route:cache names
     * every route "generated::...").
     */
    private static function nameOf(Route $route): string
    {
        $name = $route->getName();

        return $name === null || str_starts_with($name, 'generated::') ? '/'.ltrim($route->uri(), '/') : $name;
    }

    /**
     * The scheme and host the visitor's request was for.
     *
     * @return array{string, string}
     */
    private static function origin(Visitor $visitor): array
    {
        return [$visitor->scheme ?? 'http', $visitor->host ?? self::hostOf((string) ($visitor->header('host') ?? 'localhost'))];
    }

    private static function key(string $method, string $scheme, string $host, string $path): string
    {
        return strtoupper($method)."\n".strtolower($scheme)."\n".strtolower($host)."\n".$path;
    }

    /**
     * A Host header without its port, as Request::getHost() reads it.
     */
    private static function hostOf(string $header): string
    {
        return strtolower((string) preg_replace('/:\d+\z/', '', trim($header)));
    }
}
