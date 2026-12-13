<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapSet;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Tripwire;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Bans clients that request a decoy URL (a trap, see TrapSet).
 *
 * The traps are made by `shieldon:honeypot generate` and put into the
 * site's scripts by its front-end build, where no person sees them and
 * no page links to them. Scanners that pull URLs out of scripts, and
 * bots that try them, are the only ones asking. Such a request is denied
 * and asks the Firewall for a ban of $banSeconds (null for good) through
 * the verdict (BanRequest, stored by RequestedBans); the stage itself
 * stores nothing, so the panel's dry run can run it.
 *
 * The paths are public, so the honeypot shares the scanner probes'
 * defences (Tripwire): a browser's request made for another site (an
 * <img> or a link on someone else's page pointing at a trap, a link
 * ping, a prefetch) is denied but not banned unless $banCrossSite, a
 * script's fetch from the site itself and a request without Sec-Fetch
 * headers are banned, and a client that claims to be one of $crawlers
 * but reached this stage unverified is banned for
 * CLAIMED_CRAWLER_SECONDS at most. See Tripwire for the trade-off of
 * $banCrossSite: a scanner that sends Sec-Fetch-Site: cross-site escapes
 * the ban while it is off, and any page embedding a trap gets its
 * visitors banned while it is on.
 *
 * Run it after the stages that allow: an address on the IP allow list,
 * one allowed on the Rules page and a verified crawler skip it (Google
 * renders scripts and may fetch a URL it finds in one). No crawler is
 * exempt unless given: pass them (TrustedBot::defaults(), or the trusted
 * crawlers' stage's own list) only when that stage runs above this one
 * and denies impostors, as otherwise anyone may claim a name.
 *
 * With no traps (the file is missing or does not hold a valid trap
 * set), it lets everyone through. Cost: a stat() of the trap file and
 * two array lookups per request, plus parsing the file (a few kilobytes
 * of JSON) where the TrapFile has not read it yet: once per request
 * under PHP-FPM, once per worker under Octane. Laravel also reads the
 * file at boot to register the trap routes unless they are cached
 * (route:cache), so cache the routes in production.
 */
final readonly class HoneypotRule implements DescribedStage
{
    /** The longest ban of a client that claims to be a trusted crawler. */
    public const CLAIMED_CRAWLER_SECONDS = Tripwire::CLAIMED_CRAWLER_SECONDS;

    private Tripwire $tripwire;

    /**
     * @param  TrapFile|TrapSet  $traps  The trap file, read when a request reaches the stage, or the traps themselves.
     * @param  int|null  $banSeconds  How long a client that requests a trap is banned; null for good.
     * @param  iterable<mixed>  $crawlers  TrustedBot instances whose unverified claim gets a short ban only; none by default.
     * @param  bool  $banCrossSite  Whether a browser's request made for another site bans too (Tripwire).
     *
     * @throws InvalidArgumentException when $banSeconds is out of range or a crawler is not a TrustedBot.
     */
    public function __construct(
        private TrapFile|TrapSet $traps,
        ?int $banSeconds = 86400,
        iterable $crawlers = [],
        bool $banCrossSite = false,
    ) {
        if ($banSeconds !== null && ($banSeconds < 1 || $banSeconds > BanIp::MAX_SECONDS)) {
            throw new InvalidArgumentException(sprintf(
                'A honeypot ban must last between 1 and %d seconds (null for good), %d given.', BanIp::MAX_SECONDS, $banSeconds,
            ));
        }

        $this->tripwire = new Tripwire(new BanRequest($banSeconds), $crawlers, $banCrossSite);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'honeypot',
            name: 'Honeypot',
            description: 'Bans a client that requests one of the decoy URLs your front-end build hides in its scripts (made by shieldon:honeypot generate), whatever the method: no person follows them, so only scanners and bots that pull URLs out of scripts ask for them. The request is denied and the address banned for a day by default; a browser\'s request made for another site, such as an image on someone else\'s page, is denied but not banned unless you switch that on. Keep it below the allow list, the stored rules and the trusted crawlers, which let their visitors skip it; a client claiming to be a crawler it could not verify is banned for 10 minutes at most. Does nothing until the trap file exists. Checked in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['honeypot.'],
            bans: true,
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $traps = $this->traps instanceof TrapSet ? $this->traps : $this->traps->load();
        $trap = $traps?->match($visitor);

        if ($trap === null) {
            return null;
        }

        return $this->tripwire->trip($visitor, Reason::Honeypot, $trap->path);
    }
}
