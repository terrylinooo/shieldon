<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * A stage that keeps counts per visitor and can start them over.
 *
 * When a visitor proves to be a person (they pass a challenge), the
 * pipeline resets every such stage for them, so the counts that tripped
 * the challenge do not trip it again on the next request. Counting goes
 * on afterwards: a client that keeps over a limit is challenged again.
 */
interface Resettable
{
    /**
     * Forget what this stage counted for the visitor in its current windows.
     */
    public function reset(Visitor $visitor): void;
}
