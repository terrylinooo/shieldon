<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Http\RequestPath;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Pipeline\BuiltinStages;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Laravel\Probes\RouterPaths;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the scanner probes no route of the app serves through the
 * firewall.
 *
 * The shieldon middleware is a route middleware, usually on the "web"
 * group, so a request for /.env or /wp-login.php, which no route
 * matches, never reaches it. With shieldon.probes.catch_unrouted, the
 * provider appends this one to the global stack and listens to the
 * router's RouteMatched with routeMatched():
 *
 * - The router picked a catch-all route (RouterPaths::CATCH_ALL: a
 *   fallback, a route of parameters only one of which takes "/", a
 *   honeypot trap) for a probe: the firewall runs before the route's
 *   middleware and controller, so a catch-all that renders pages,
 *   proxies to another system or looks a slug up never does that work
 *   for a scanner.
 * - No route took the request (a 404 the router threw), or a route that
 *   looks the path up (RouterPaths::LOOKUP: "/{slug}", "/storage/{path}")
 *   answered 404: the firewall runs after, that route taken not to serve
 *   the path (RouterPaths::unserved()), and its deny replaces the 404.
 *   Where the firewall already ran on the request (the shieldon
 *   middleware on that route, or global), it had taken the route for
 *   serving the path; then only the probes stage looks again
 *   (FirewallMiddleware::reinspected()), so no other stage counts the
 *   request twice, and only when no stage allowed it outright.
 *
 * The firewall (FirewallMiddleware::blocked()) runs the whole pipeline,
 * so the allow list, the stored rules and the trusted crawlers still come
 * first, and once per request. A request a route with a fixed path
 * answered (not a 404 of a lookup route) costs a status read and the
 * route's kind, nothing else; one the firewall already inspected, the
 * same. A 404 of a lookup route or of no route reads the settings and the
 * catalogue. So does each request a catch-all route takes, on
 * RouteMatched: a single-page app or a CMS answering every page from one
 * catch-all pays for those on every page (they are built once per
 * container, so that is a lookup, then a match of the path).
 */
final readonly class CatchProbes
{
    public function __construct(private Container $container, private Config $config) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404) {
            return $response;
        }

        $route = $request->route();
        $kind = $route instanceof Route ? RouterPaths::kindOf($route) : null;
        $inspected = $request->attributes->has(FirewallMiddleware::INSPECTED);

        // A route of the app that answered 404 on its own (a missing
        // model, say), or a request the firewall saw without a route
        // serving its path, which the probes stage judged then.
        if ($kind === RouterPaths::ROUTE || ($inspected && $kind !== RouterPaths::LOOKUP) || ! $this->isProbe($request)) {
            return $response;
        }

        $firewall = $this->container->make(FirewallMiddleware::class);
        $check = $inspected
            ? fn (): ?Response => $firewall->reinspected($request, $this->container->make(ProbeRule::class))
            : fn (): ?Response => $firewall->blocked($request);
        $routes = $this->container->make(AppRoutes::class);
        $blocked = $kind === RouterPaths::LOOKUP && $routes instanceof RouterPaths ? $routes->unserved($request, $check) : $check();

        return $blocked ?? $response;
    }

    /**
     * Before a catch-all route runs, answer a probe with the firewall's
     * deny (see the class).
     *
     * @throws HttpResponseException with the firewall's answer to a probe it blocks.
     */
    public function routeMatched(RouteMatched $event): void
    {
        $request = $event->request;

        if ($request->attributes->has(FirewallMiddleware::INSPECTED) || RouterPaths::kindOf($event->route) !== RouterPaths::CATCH_ALL
            || ! $this->isProbe($request)) {
            return;
        }

        $blocked = $this->container->make(FirewallMiddleware::class)->blocked($request);

        if ($blocked !== null) {
            throw new HttpResponseException($blocked);
        }
    }

    /**
     * Whether the firewall is on, the probes stage too, and the path is
     * one of the catalogue's.
     */
    private function isProbe(Request $request): bool
    {
        return (bool) $this->config->get('shieldon.enabled', true)
            && $this->container->make(PipelineLayout::class)->isEnabled(BuiltinStages::PROBES)
            && $this->container->make(ProbeCatalogue::class)->isProbe(RequestPath::normalize($request->getPathInfo()));
    }
}
