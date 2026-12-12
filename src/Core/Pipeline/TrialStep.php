<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Shieldon\Core\Enums\TrialOutcome;
use Shieldon\Core\Inspection\Verdict;

/**
 * What one stage did in a dry run of the pipeline.
 */
final readonly class TrialStep
{
    public function __construct(
        public string $stage,
        public TrialOutcome $outcome,
        public ?Verdict $verdict = null,
    ) {}
}
