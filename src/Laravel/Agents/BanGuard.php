<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Inspection\Rules\TrustedBotRule;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\ApiKey;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * The hard limits on bans made with an API key, which no key, scope or
 * approval gets past, on the REST API and the MCP server alike:
 *
 * - never a private or reserved range, an address in
 *   shieldon.edge.never_block (the server's own), one on the allow list
 *   (in the settings or as an allow rule) or a search engine crawler
 *   TrustedBotRule verified: the same exclusions as the edge sync
 *   (EdgeSafety), crawlers checked whatever edge.skip_trusted_bots says;
 * - at most ApiKeys::bansPerHour() bans an hour per key.
 *
 * People signing in to the panel are not held to them: they see what
 * they ban. A list that cannot be read refuses every ban (Unchecked)
 * rather than letting one through unchecked.
 */
final readonly class BanGuard
{
    /** The window of the per-key limit, in seconds. */
    public const WINDOW = 3600;

    public function __construct(
        private EdgeSetup $setup,
        private RuleRepository $rules,
        private Container $app,
        private RateLimiter $limiter,
        private ApiKeys $keys,
        private PanelAuth $auth,
        private AuditTrail $audit,
    ) {}

    /**
     * Why no key may ban $ip (canonical), or null when one may.
     */
    public function refusal(string $ip): ?BanRefusal
    {
        try {
            $settings = $this->setup->settings();
            $safety = new EdgeSafety(
                Options::of($settings, 'edge')->strings('never_block'),
                Options::of($settings, 'rules.ip')->strings('allow'),
                $this->app->make(TrustedBotRule::class)->isVerified(...),
            );
            $exclusion = $safety->exclusion(new EdgeEntry($ip));
            $rule = $this->rules->find($ip);
        } catch (Throwable) {
            return BanRefusal::Unchecked;
        }

        return match (true) {
            $exclusion === EdgeExclusion::Reserved => BanRefusal::Reserved,
            $exclusion === EdgeExclusion::NeverBlock => BanRefusal::NeverBlock,
            $exclusion === EdgeExclusion::Allowed, $rule?->type === RuleType::Allow => BanRefusal::Allowed,
            $exclusion === EdgeExclusion::TrustedBot => BanRefusal::TrustedBot,
            default => null,
        };
    }

    /**
     * Bans $key may still make this hour.
     */
    public function left(ApiKey $key): int
    {
        return max(0, $this->limiter->remaining(self::counter($key), $this->keys->bansPerHour($key)));
    }

    /**
     * A ban about to be made on $request: refused (and recorded) when it
     * comes with a key and a hard limit forbids it, counted against the
     * key's hourly limit otherwise. A person's ban passes untouched.
     *
     * @throws BanRefused
     */
    public function check(Request $request, string $ip): void
    {
        $key = $this->auth->actor($request)?->apiKey;

        if ($key === null) {
            return;
        }

        $refusal = $this->refusal($ip);

        if ($refusal !== null) {
            $this->refuse($request, $ip, $refusal);
        }

        $this->take($request, $key, $ip);
    }

    /**
     * Count one ban of $key's, or refuse it past the hour's limit.
     *
     * @throws BanRefused
     */
    public function take(Request $request, ApiKey $key, string $ip): void
    {
        $counter = self::counter($key);
        $limit = $this->keys->bansPerHour($key);

        if ($limit === 0 || $this->limiter->tooManyAttempts($counter, $limit)) {
            $this->refuse($request, $ip, BanRefusal::Limit, $limit === 0 ? self::WINDOW : $this->limiter->availableIn($counter));
        }

        $this->limiter->hit($counter, self::WINDOW);
    }

    /**
     * Record that a ban of $ip was refused, and refuse it.
     *
     * @throws BanRefused
     */
    public function refuse(Request $request, string $ip, BanRefusal $refusal, ?int $retryAfter = null): never
    {
        $this->audit->record($request, AuditEvent::BanRefused, $ip, after: ['reason' => $refusal->value]);

        throw new BanRefused($refusal, $ip, $retryAfter);
    }

    private static function counter(ApiKey $key): string
    {
        return 'shieldon-key-bans:'.$key->keyId;
    }
}
