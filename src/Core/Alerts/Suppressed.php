<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Enums\AlertKind;

/**
 * Alerts of one kind that AlertThrottle held back, from the start of the
 * first window that held one back to the end of the last.
 */
final readonly class Suppressed
{
    /**
     * @param  int  $count  How many were held back, at least one.
     * @param  DateTimeImmutable  $from  When the first of the windows opened.
     * @param  DateTimeImmutable  $until  When the last of them closed.
     *
     * @throws InvalidArgumentException for a count below one.
     */
    public function __construct(
        public AlertKind $kind,
        public int $count,
        public DateTimeImmutable $from,
        public DateTimeImmutable $until,
    ) {
        if ($count < 1) {
            throw new InvalidArgumentException(sprintf('A summary counts at least one alert held back, %d given.', $count));
        }
    }
}
