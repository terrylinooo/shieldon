<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Shieldon\Laravel\Enums\BanRefusal;

/**
 * A ban made with an API key that a hard limit refuses (BanGuard): 422
 * with the reason under "refusal" and the message under "ip", or 429
 * with Retry-After once the key has made its bans for the hour.
 */
final class BanRefused extends AgentRefused
{
    public function __construct(public readonly BanRefusal $refusal, string $ip, ?int $retryAfter = null)
    {
        $message = $refusal->message($ip);

        parent::__construct(
            $message,
            $refusal === BanRefusal::Limit ? 429 : 422,
            ['refusal' => $refusal->value, 'errors' => ['ip' => [$message]]],
            $retryAfter === null ? [] : ['Retry-After' => (string) max(1, $retryAfter)],
        );
    }
}
