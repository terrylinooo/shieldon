<?php

declare(strict_types=1);

namespace Shieldon\Core\Clock;

use DateTimeImmutable;
use Shieldon\Core\Contracts\Clock;

final readonly class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable;
    }
}
