<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class DenyEveryone implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return Verdict::deny(Reason::Denylisted);
    }
}
