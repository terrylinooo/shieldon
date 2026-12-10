<?php

declare(strict_types=1);

namespace Shieldon\Core\Clock;

use DateTimeImmutable;
use Shieldon\Core\Contracts\Clock;

/**
 * A clock that only moves when told to. Meant for tests.
 */
final class FrozenClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(DateTimeImmutable|int $now = 0)
    {
        $this->now = is_int($now) ? (new DateTimeImmutable)->setTimestamp($now) : $now;
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function set(DateTimeImmutable|int $now): void
    {
        $this->now = is_int($now) ? $this->now->setTimestamp($now) : $now;
    }

    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify(sprintf('%+d seconds', $seconds));
    }
}
