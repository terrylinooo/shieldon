<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Why a ban was left out of what an edge firewall is told to block.
 */
enum EdgeExclusion: string
{
    /** A private, loopback, documentation or other special-purpose range (IANA registries), never routed to the site from the internet. */
    case Reserved = 'reserved';

    /** One of the addresses configured never to be blocked, such as the server's own. */
    case NeverBlock = 'never_block';

    /** On the allow list. */
    case Allowed = 'allowed';

    /** A search engine or social network crawler verified by DNS. */
    case TrustedBot = 'trusted_bot';

    /** The edge firewall cannot hold it (EdgeBlocklist::normalize() returned null). */
    case Unsupported = 'unsupported';
}
