<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Support;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Shieldon\Core\Contracts\Clock;

/**
 * The application's clock, so $this->travel() and Carbon::setTestNow() move
 * Shieldon's time windows in tests.
 */
final readonly class CarbonClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return Carbon::now()->toDateTimeImmutable();
    }
}
