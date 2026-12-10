<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Gives every visitor the same verdict; bind an instance in a test.
 */
final readonly class FixedVerdict implements Stage
{
    public function __construct(private ?Verdict $verdict = null) {}

    public function inspect(Visitor $visitor): ?Verdict
    {
        return $this->verdict;
    }
}
