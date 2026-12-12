<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Shieldon\Core\Enums\FindingSeverity;
use Shieldon\Core\Enums\OrderProblem;

/**
 * One thing the order judge found: the problem, the stage it is about
 * and, when another stage causes it, that one.
 */
final readonly class OrderFinding
{
    public function __construct(
        public OrderProblem $problem,
        public ?string $stage = null,
        public ?string $other = null,
    ) {}

    public function severity(): FindingSeverity
    {
        return $this->problem->severity();
    }

    public function isError(): bool
    {
        return $this->severity() === FindingSeverity::Error;
    }
}
