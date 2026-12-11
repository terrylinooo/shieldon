<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * What an alert to administrators is about.
 *
 * The values match the event names of shieldon.notifications.events and
 * the kinds of FirewallAlert in the Laravel layer (a test keeps them in
 * step), so one list of names serves both.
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
