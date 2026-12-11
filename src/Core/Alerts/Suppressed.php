<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use DateTimeImmutable;
use Shieldon\Core\Enums\AlertKind;

/**
 * Alerts of one kind that AlertThrottle held back during one window.
 */
final readonly class Suppressed
{
    /**
     * @param  int  $count  How many were held back, at least one.
     * @param  DateTimeImmutable  $from  When the window opened.
     * @param  DateTimeImmutable  $until  When it closed.
     */
    public function __construct(
        public AlertKind $kind,
        public int $count,
        public DateTimeImmutable $from,
        public DateTimeImmutable $until,
    ) {}
}
