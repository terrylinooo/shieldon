<?php

declare(strict_types=1);

namespace Shieldon\Core\Queries;

use DateTimeImmutable;

/**
 * How many log entries fell in the 24 hours from $since.
 */
final readonly class DailyCount
{
    public function __construct(
        public DateTimeImmutable $since,
        public int $count,
    ) {}
}
