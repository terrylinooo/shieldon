<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Rules\Rule;

/**
 * Dispatched when an administrator takes back an allow (RevokeAllow).
 */
final readonly class AllowRevoked
{
    /**
     * @param  Rule  $rule  The allow that was deleted.
     */
    public function __construct(public Rule $rule) {}
}
