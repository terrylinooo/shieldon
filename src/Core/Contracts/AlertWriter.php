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
 */
interface AlertWriter
{
    /**
     * The alert about one ban.
     */
    public function forEvent(IpBanned|BanEscalated $event): Alert;

    /**
     * The summary of the alerts of one kind AlertThrottle held back. Its
     * kind is never AlertKind::Test: test alerts are never held back.
     */
    public function summary(Suppressed $suppressed): Alert;

    /**
     * A message to check that a channel works.
     */
    public function test(DateTimeImmutable $now): Alert;
}
