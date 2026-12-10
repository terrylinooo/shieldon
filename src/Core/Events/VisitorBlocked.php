<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use DateTimeImmutable;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Dispatched when a visitor receives any verdict other than allow.
 *
 * Listeners that log it should keep $occurredAt: a queued listener runs
 * later than the request it records.
 */
final readonly class VisitorBlocked
{
    public function __construct(
        public Visitor $visitor,
        public Verdict $verdict,
        public DateTimeImmutable $occurredAt,
    ) {}
}
