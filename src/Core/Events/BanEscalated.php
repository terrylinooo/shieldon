<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use DateTimeImmutable;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Visitor;

/**
 * Dispatched when a temporarily banned visitor kept sending requests and
 * their ban became permanent (2.x notified on this "failed attempts in a
 * row" event). The address stays banned until an administrator lifts it.
 */
final readonly class BanEscalated
{
    /**
     * @param  Reason  $reason  Why the visitor was banned in the first place.
     * @param  int  $attempts  The quick attempts that made the ban permanent.
     */
    public function __construct(
        public Visitor $visitor,
        public Reason $reason,
        public int $attempts,
        public DateTimeImmutable $occurredAt,
    ) {}
}
