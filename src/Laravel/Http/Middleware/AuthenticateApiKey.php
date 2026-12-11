<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelActor;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lets only a valid API key reach the REST API: "Authorization: Bearer
 * shd_...". No session, no cookie, no CSRF token: each request carries
 * its key.
 *
 * A key is refused (401) when it is unknown or revoked, its secret is
 * wrong, it has expired, it comes from an address outside its allow
 * list, or its account is gone; a refusal of a real key goes into the
 * audit log. Refusals are counted per address: after FAILURES a minute
 * the address gets 429 without its key being looked at. A key that
 * passes is held to its rate limit (429 past it), its last use noted,
 * and from then on PanelAuth answers for it: RequirePermission checks
 * the key's scopes, held by its account today, and AuditTrail names the
 * key as the actor.
 *
 * On the REST API a key whose writes need a person's approval only
 * reads (ApiKeys::forRest()), and its 403 for a write says why; on the MCP server ("mcp") it holds all its
 * scopes, and the tools turn its writes into requests for approval.
 *
 * Keys belong to the panel's accounts, so in gate mode the API is not
 * found.
 */
final readonly class AuthenticateApiKey
{
    public const FAILURES = 20;

    /** The MCP server: a key's writes are its tools' to hold for approval. */
    public const MCP = 'mcp';

    public function __construct(
        private ApiKeys $keys,
        private PanelAuth $auth,
        private RateLimiter $limiter,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $surface = 'rest'): Response
    {
        if ($this->auth->mode() === PanelAuthMode::Gate) {
            throw new NotFoundHttpException;
        }

        $failures = 'shieldon-api-refused:'.$request->ip();

        if ($this->limiter->tooManyAttempts($failures, self::FAILURES)) {
            return self::tooMany($this->limiter->availableIn($failures));
        }

        $check = $this->keys->authenticate($request->bearerToken(), $request->ip());

        if ($check->key === null || $check->account === null || $check->permissions === null) {
            $this->limiter->hit($failures, 60);

            if ($check->key !== null) {
                $this->audit->recordAs(AuditActor::guest(), $request, AuditEvent::ApiKeyRefused, $check->key->prefix(), after: ['reason' => $check->failure]);
            }

            // The answer never says why, so it tells nothing about which keys exist.
            return new JsonResponse(
                ['message' => 'A valid API key is needed: "Authorization: Bearer shd_...".'],
                401,
                ['WWW-Authenticate' => 'Bearer'],
            );
        }

        $key = $check->key;
        $limit = $this->keys->rateLimit($key);
        $counter = 'shieldon-api:'.$key->keyId;

        if ($this->limiter->tooManyAttempts($counter, $limit)) {
            return self::tooMany($this->limiter->availableIn($counter), $limit);
        }

        $this->limiter->hit($counter, 60);
        $this->keys->touch($key, $request->ip());
        $permissions = $surface === self::MCP ? $check->permissions : $this->keys->forRest($key, $check->permissions);
        $this->auth->actAs($request, new PanelActor($permissions, $check->account, $check->mustSetUpTwoFactor, $key, $check->permissions));

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) $this->limiter->remaining($counter, $limit));

        return $response;
    }

    private static function tooMany(int $seconds, ?int $limit = null): JsonResponse
    {
        $headers = ['Retry-After' => (string) max(1, $seconds)];

        if ($limit !== null) {
            $headers['X-RateLimit-Limit'] = (string) $limit;
            $headers['X-RateLimit-Remaining'] = '0';
        }

        return new JsonResponse(['message' => sprintf('Too many requests. Try again in %d seconds.', max(1, $seconds))], 429, $headers);
    }
}
