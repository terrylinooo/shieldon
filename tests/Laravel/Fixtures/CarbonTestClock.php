<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Shieldon\Core\Contracts\Clock;

/**
 * The application clock, with advance() for the contract tests: it moves
 * Carbon's test time, so Laravel cache expiry moves with it.
 */
final class CarbonTestClock implements Clock
{
    public function __construct()
    {
        Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    }

    public function now(): DateTimeImmutable
    {
        return Carbon::now()->toDateTimeImmutable();
    }

    public function advance(int $seconds): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    }
}
