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

    /** A client requested a decoy URL of the honeypot and is banned. */
    case HoneypotBan = 'honeypot_ban';

    /**
     * A client kept requesting paths vulnerability scanners try and is
     * banned. Apart from honeypot_ban: such probes are the internet's
     * background noise, far more frequent than a decoy URL's hit, so a
     * site may want the one alert without the other.
     */
    case ProbeBan = 'probe_ban';

    /** Another stage (an app's) asked for a ban with its deny (RequestedBans). */
    case StageBan = 'stage_ban';

    /**
     * The kind of alert a ban event calls for.
     */
    public static function fromEvent(IpBanned|BanEscalated $event): self
    {
        return match (true) {
            $event instanceof BanEscalated => self::BanEscalated,
            $event->manual => self::ManualBan,
            // Without an administrator, only a stage's request stores a deny.
            $event->rule->type === RuleType::Deny => match ($event->rule->reason) {
                Reason::Honeypot => self::HoneypotBan,
                Reason::ScanProbe => self::ProbeBan,
                default => self::StageBan,
            },
            default => self::TemporaryBan,
        };
    }
}
