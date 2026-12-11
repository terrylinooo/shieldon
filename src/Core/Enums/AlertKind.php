<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * What an alert to administrators is about.
 *
 * The values double as the event names the framework integrations use in
 * their configuration, so one list of names serves every platform.
 */
enum AlertKind: string
{
    /** A temporarily banned visitor kept sending requests; the ban became permanent. */
    case BanEscalated = 'ban_escalated';

    /** A visitor tripped a filter and is banned for a while. */
    case TemporaryBan = 'temporary_ban';

    /** An administrator banned an address. */
    case ManualBan = 'manual_ban';

    /** A test message, to check that a channel works. AlertThrottle never holds it back. */
    case Test = 'test';

    /**
     * The kind of alert a ban event calls for.
     */
    public static function fromEvent(IpBanned|BanEscalated $event): self
    {
        return match (true) {
            $event instanceof BanEscalated => self::BanEscalated,
            $event->manual => self::ManualBan,
            default => self::TemporaryBan,
        };
    }
}
