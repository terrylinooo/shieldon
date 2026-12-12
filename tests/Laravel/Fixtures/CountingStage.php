<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Lets everyone through and counts the requests it sees; bind an instance in a test.
 */
final class CountingStage implements Stage
{
    public int $seen = 0;

    public function inspect(Visitor $visitor): ?Verdict
    {
        $this->seen++;

        return null;
    }
}
