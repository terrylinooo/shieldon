<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * What the firewall decides to do with a visitor.
 */
enum Action: string
{
    case Allow = 'allow';
    case Deny = 'deny';
    case Challenge = 'challenge';
    case Queue = 'queue';
}
