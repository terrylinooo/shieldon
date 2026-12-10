<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use Psr\Clock\ClockInterface;

/**
 * The source of the current time for everything time-based in Shieldon.
 *
 * It is a PSR-20 clock, so any PSR-20 implementation can be wrapped in one
 * line. Tests use Shieldon\Core\Clock\FrozenClock.
 */
interface Clock extends ClockInterface {}
