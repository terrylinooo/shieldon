<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Shieldon\Core\Firewall;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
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

    /** The request attribute that holds the verdict the firewall gave it. */
    public const VERDICT = 'shieldon.verdict';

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
        return $this->blocked($request) ?? $next($request);
    }

    /**
     * The firewall's answer to a request it blocks, or null for one it
     * lets through, one already inspected, the challenge form, or any
     * while shieldon.enabled is off. Inspects the request at most once.
     */
    public function blocked(Request $request): ?Response
    {
        if (! $this->config->get('shieldon.enabled', true) || $this->isChallengeForm($request) || $request->attributes->has(self::INSPECTED)) {
            return null;
        }

        $request->attributes->set(self::INSPECTED, true);
        $verdict = $this->container->make(Firewall::class)->inspect($this->visitors->fromRequest($request));
        $request->attributes->set(self::VERDICT, $verdict);

        return $verdict->isAllowed() ? null : $this->container->make(VerdictResponder::class)->respond($request, $verdict);
    }

    /**
     * A second look by $stage alone at a request the firewall let through
     * undecided (Verdict::$undecided: every stage passed it, none allowed
     * it), answered as blocked() answers; null for any other request. See
     * Firewall::inspectWith().
     */
    public function reinspected(Request $request, Stage $stage): ?Response
    {
        $previous = $request->attributes->get(self::VERDICT);

        if (! $previous instanceof Verdict || ! $previous->undecided) {
            return null;
        }

        $verdict = $this->container->make(Firewall::class)->inspectWith($stage, $this->visitors->fromRequest($request), $previous);
        $request->attributes->set(self::VERDICT, $verdict);

        return $verdict->isAllowed() ? null : $this->container->make(VerdictResponder::class)->respond($request, $verdict);
    }

    private function isChallengeForm(Request $request): bool
    {
        $path = Options::from($this->config, 'captcha')->section('route')->string('path', 'shieldon/challenge');

        return $request->isMethod('POST') && $request->path() === (trim($path, '/') === '' ? '/' : trim($path, '/'));
    }
}
