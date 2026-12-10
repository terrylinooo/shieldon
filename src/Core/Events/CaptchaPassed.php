<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Inspection\Visitor;

/**
 * Dispatched when a visitor solves a challenge's CAPTCHA.
 */
final readonly class CaptchaPassed
{
    /**
     * @param  bool  $banLifted  Whether a temporary ban of the visitor was deleted.
     */
    public function __construct(
        public Visitor $visitor,
        public bool $banLifted,
    ) {}
}
