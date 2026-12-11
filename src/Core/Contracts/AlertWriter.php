<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use DateTimeImmutable;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\Suppressed;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Words the alerts about the firewall's bans.
 *
 * Core ships AlertComposer, in English unless you pass it your own
 * messages; implement this to word them some other way entirely.
 *
 * Each kind of event has its own method, so alerts about other events
 * (a flood of blocked visitors, say) will come as new methods, added in a
 * major release or with a default in a base class, rather than by
 * widening forBan(), whose events stay the two kinds of ban.
 */
interface AlertWriter
{
    /**
     * The alert about one ban: a new one (IpBanned) or one made permanent
     * (BanEscalated).
     */
    public function forBan(IpBanned|BanEscalated $event): Alert;

    /**
     * The summary of the alerts of one kind AlertThrottle held back.
     */
    public function summary(Suppressed $suppressed): Alert;

    /**
     * A message to check that a channel works; its kind is null.
     */
    public function test(DateTimeImmutable $now): Alert;
}
