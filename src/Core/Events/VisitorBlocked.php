<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Dispatched when a visitor receives any verdict other than allow.
 */
final readonly class VisitorBlocked
{
    public function __construct(
        public Visitor $visitor,
        public Verdict $verdict,
    ) {}
}
