<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Which kind of ban an alert to administrators is about. A test alert, or
 * a message of your own, has no kind (Alert::$kind is null).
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
