<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Rules\Rule;

/**
 * Dispatched when an administrator lifts a ban (UnbanIp).
 */
final readonly class IpUnbanned
{
    /**
     * @param  Rule  $rule  The ban that was deleted.
     */
    public function __construct(public Rule $rule) {}
}
