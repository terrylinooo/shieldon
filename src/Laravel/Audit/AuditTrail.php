<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Storage\AuditStore;
use Throwable;

/**
 * Writes the audit log: every change made in the panel, through the
 * REST API or with an Artisan command that changes rules or accounts,
 * every sign-in, failed or not, and every API key refused. Each entry names who (AuditActor), what (AuditEvent),
 * the target, what it was before and after, and the address and user
 * agent of the request.
 *
 * The callers pass no secret (passwords, codes, TOTP secrets, edge
 * credentials: a credential is recorded as "set" or "cleared", by its
 * key only), and any value under a key that names one (password, secret,
 * token, ...) is replaced by "[redacted]" here as well, in case a caller
 * forgets.
 *
 * The entry is written after the change, in the same request. A failure
 * to write it is reported (ExceptionHandler) and never undoes the change
 * or fails the request: the change is made already, and a missing table
 * must not lock administrators out of the panel.
 */
final readonly class AuditTrail
{
    public const REDACTED = '[redacted]';

    /** The keys whose values are never recorded. */
    private const SECRET_KEY = '/pass(word|phrase)|secret|token|credential|recovery|otpauth/i';

    public function __construct(
        private AuditStore $store,
        private PanelAuth $auth,
        private Clock $clock,
        private ExceptionHandler $exceptions,
    ) {}

    /**
     * A change made in the panel by whoever is signed in.
     *
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    public function record(Request $request, AuditEvent $event, ?string $target = null, ?array $before = null, ?array $after = null): void
    {
        $this->recordAs($this->actor($request), $request, $event, $target, $before, $after);
    }

    /**
     * An event of $actor's: a sign-in, before the session says who it is.
     *
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    public function recordAs(AuditActor $actor, Request $request, AuditEvent $event, ?string $target = null, ?array $before = null, ?array $after = null): void
    {
        $this->write($actor, $event, $target, $before, $after, $request->ip(), $request->userAgent());
    }

    /**
     * A change made with an Artisan command.
     *
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    public function console(string $command, AuditEvent $event, ?string $target = null, ?array $before = null, ?array $after = null): void
    {
        $this->write(AuditActor::console($command), $event, $target, $before, $after, null, null);
    }

    /**
     * Who is signed in to the panel on this request.
     */
    public function actor(Request $request): AuditActor
    {
        $actor = $this->auth->actor($request);

        return match (true) {
            $actor?->apiKey !== null => AuditActor::apiKey($actor->apiKey, $actor->account),
            $actor?->account !== null => AuditActor::account($actor->account),
            $actor !== null => AuditActor::appUser($request->user()),
            default => AuditActor::guest(),
        };
    }

    /**
     * $values with every value under a secret's key replaced, at any depth.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY, $key) === 1) {
                $values[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }

    /**
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    private function write(AuditActor $actor, AuditEvent $event, ?string $target, ?array $before, ?array $after, ?string $ip, ?string $userAgent): void
    {
        try {
            $this->store->add(
                $actor,
                $event->value,
                $event->resource(),
                $target,
                $before === null ? null : self::redact($before),
                $after === null ? null : self::redact($after),
                $ip,
                $userAgent,
                $this->clock->now()->getTimestamp(),
            );
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }
}
