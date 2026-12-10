<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

/**
 * What a stored rule does to the visitors of its IP address.
 */
enum RuleType: string
{
    /** Let the visitor through and skip every later stage. 2.x: action 1. */
    case Allow = 'allow';

    /** Refuse the visitor. 2.x: action 0. */
    case Deny = 'deny';

    /**
     * Challenge the visitor; passing the challenge lifts the ban. Repeated
     * attempts while banned escalate it to Deny. 2.x: action 2.
     */
    case TemporaryDeny = 'temporary_deny';
}
