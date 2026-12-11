<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What an alert to administrators is about.
 *
 * The values match the event names of shieldon.notifications.events in the
 * Laravel layer, so one list of names serves both.
 */
enum AlertKind: string
{
    /** A temporarily banned visitor kept sending requests; the ban became permanent. */
    case BanEscalated = 'ban_escalated';

    /** A visitor tripped a filter and is banned for a while. */
    case TemporaryBan = 'temporary_ban';

    /** An administrator banned an address. */
    case ManualBan = 'manual_ban';

    /** A test message, to check that a channel works. Never throttled. */
    case Test = 'test';
}
