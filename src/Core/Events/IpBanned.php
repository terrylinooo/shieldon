<?php

declare(strict_types=1);

namespace Shieldon\Core\Events;

use Shieldon\Core\Rules\Rule;

/**
 * Dispatched when a ban is stored: by an administrator (BanIp), or
 * automatically when a challenged visitor is banned for a while
 * (TemporaryBans, through the Firewall).
 */
final readonly class IpBanned
{
    /**
     * @param  Rule  $rule  The ban as stored.
     * @param  bool  $manual  Whether an administrator banned the address.
     */
    public function __construct(
        public Rule $rule,
        public bool $manual,
    ) {}
}
