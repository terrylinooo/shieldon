<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * An app's stage letting its own monitoring in with an allow that gives
 * no reason.
 */
final class AllowWithoutReason implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return $visitor->userAgent === 'monitor' ? Verdict::allow() : null;
    }
}
