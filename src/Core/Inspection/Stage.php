<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * One step of the inspection pipeline: a rule or a filter.
 */
interface Stage
{
    /**
     * Return a verdict to stop the pipeline, or null to hand the visitor
     * to the next stage.
     */
    public function inspect(Visitor $visitor): ?Verdict;
}
