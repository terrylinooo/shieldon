<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Shieldon\Core\Firewall;
use Shieldon\Laravel\Http\VerdictResponder;
use Shieldon\Laravel\Http\VisitorFactory;
use Shieldon\Laravel\Support\Options;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inspects each request and answers the ones it blocks.
 *
 * The firewall is resolved after the shieldon.enabled check, not injected:
 * building it loads the settings (cache, then the settings table), so the
 * switch must turn Shieldon off without touching them, for example while
 * that table is missing or the database is down.
 *
 * The responder (views, translations, URLs, CAPTCHA drivers) is resolved
 * only for a blocked request, so a request let through, or an app that
 * serves only JSON, never builds those services for Shieldon.
 *
 * A request is inspected once, however many times the middleware is on
 * its way (globally and on a route, as on the honeypot's routes): the
 * filters would otherwise count it twice.
 */
final readonly class FirewallMiddleware
{
    /** The request attribute that marks a request already inspected. */
    public const INSPECTED = 'shieldon.inspected';

    public function __construct(
        private VisitorFactory $visitors,
        private Container $container,
        private Config $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->get('shieldon.enabled', true) || $this->isChallengeForm($request) || $request->attributes->has(self::INSPECTED)) {
            return $next($request);
        }

        $request->attributes->set(self::INSPECTED, true);
        $verdict = $this->container->make(Firewall::class)->inspect($this->visitors->fromRequest($request));

        if ($verdict->isAllowed()) {
            return $next($request);
        }

        return $this->container->make(VerdictResponder::class)->respond($request, $verdict);
    }

    /**
     * The challenge form posts to its own route, which must reach its
     * controller even where this middleware runs globally: a challenged
     * visitor would otherwise be challenged again instead of answering.
     * The path is compared as it is: Request::is() would read a "*" in it
     * as a wildcard and let more requests skip the firewall.
     */
    private function isChallengeForm(Request $request): bool
    {
        $path = Options::from($this->config, 'captcha')->section('route')->string('path', 'shieldon/challenge');

        return $request->isMethod('POST') && $request->path() === (trim($path, '/') === '' ? '/' : trim($path, '/'));
    }
}
