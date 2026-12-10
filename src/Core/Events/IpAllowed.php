<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Rules\Rule;

/**
 * Dispatched when an administrator allows an IP address (AllowIp).
 */
final readonly class IpAllowed
{
    /**
     * @param  Rule  $rule  The allow as stored.
     */
    public function __construct(public Rule $rule) {}
}
