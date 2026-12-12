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
 * The paths are public, so a request a browser makes for another site is
 * denied but not banned: anyone could put a trap in an <img> or a link
 * and have their visitors banned. A browser says where a request comes
 * from (Sec-Fetch-Site), what it is for (Sec-Fetch-Dest), how it is made
 * (Sec-Fetch-Mode) and whether it is a prefetch (Sec-Purpose). Only a
 * script's fetch from the site itself is banned: Site same-origin or
 * none, Dest empty, Mode cors or same-origin, and no Sec-Purpose. That
 * leaves out an <a ping> or a <link rel=prefetch> on the site's own pages
 * (Mode no-cors, or a Sec-Purpose), which a sanitizer letting users post
 * HTML might allow. A request that sends none of the Sec-Fetch headers,
 * as scanners, scripts and command-line clients do, is banned too.
 *
 * The trade-off: the headers are the client's word. A scanner that sends
 * Sec-Fetch-Site: cross-site (or any of the values above) with every
 * request is never banned by this stage; each of its requests to a trap
 * is still denied and logged. A browser too old to send the headers
 * (before 2023 for Safari) is banned whatever made the request.
 *
 * Run it after the stages that allow: an address on the IP allow list,
 * one allowed on the Rules page and a verified crawler skip it (Google
 * renders scripts and may fetch a URL it finds in one). A client that
 * claims to be one of $crawlers but reached this stage unverified (the
 * DNS lookup budget was spent, or the lookup failed) is banned for
 * CLAIMED_CRAWLER_SECONDS at most, so a real crawler is not shut out for
 * long and a scanner borrowing its name still is. No crawler is exempt
 * unless given: pass them (TrustedBot::defaults(), or the trusted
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
    public const CLAIMED_CRAWLER_SECONDS = 600;

    /** The Sec-Fetch-Site values of a request a site's own script, or the visitor, made. */
    private const OWN = ['same-origin', 'none'];

    /** The Sec-Fetch-Mode values of a script's fetch() or XMLHttpRequest. */
    private const SCRIPTED = ['cors', 'same-origin'];

    /**
     * @var list<TrustedBot>
     */
    private array $crawlers;

    private BanRequest $ban;

    /**
     * @param  TrapFile|TrapSet  $traps  The trap file, read when a request reaches the stage, or the traps themselves.
     * @param  int|null  $banSeconds  How long a client that requests a trap is banned; null for good.
     * @param  iterable<mixed>  $crawlers  TrustedBot instances whose unverified claim gets a short ban only; none by default.
     *
     * @throws InvalidArgumentException when $banSeconds is out of range or a crawler is not a TrustedBot.
     */
    public function __construct(
        private TrapFile|TrapSet $traps,
        ?int $banSeconds = 86400,
        iterable $crawlers = [],
    ) {
        if ($banSeconds !== null && ($banSeconds < 1 || $banSeconds > BanIp::MAX_SECONDS)) {
            throw new InvalidArgumentException(sprintf(
                'A honeypot ban must last between 1 and %d seconds (null for good), %d given.', BanIp::MAX_SECONDS, $banSeconds,
            ));
        }

        $list = [];

        foreach ($crawlers as $bot) {
            if (! $bot instanceof TrustedBot) {
                throw new InvalidArgumentException(sprintf('Trusted crawlers must be %s instances.', TrustedBot::class));
            }

            $list[] = $bot;
        }

        $this->crawlers = $list;
        $this->ban = new BanRequest($banSeconds);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'honeypot',
            name: 'Honeypot',
            description: 'Bans a client that requests one of the decoy URLs your front-end build hides in its scripts (made by shieldon:honeypot generate), whatever the method: no person follows them, so only scanners and bots that pull URLs out of scripts ask for them. The request is denied and the address banned for a day by default; a browser\'s request for another site, such as an image on its page, is denied but not banned. Keep it below the allow list, the stored rules and the trusted crawlers, which let their visitors skip it; a client claiming to be a crawler it could not verify is banned for 10 minutes at most. Does nothing until the trap file exists. Checked in memory.',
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

        if (! self::bannable($visitor)) {
            return Verdict::deny(Reason::Honeypot, sprintf(
                '%s, Sec-Fetch-Site %s, Sec-Fetch-Dest %s, Sec-Fetch-Mode %s%s: a browser\'s request, not banned',
                $trap->path,
                $visitor->header('sec-fetch-site') ?? '-',
                $visitor->header('sec-fetch-dest') ?? '-',
                $visitor->header('sec-fetch-mode') ?? '-',
                $visitor->header('sec-purpose') === null ? '' : ', Sec-Purpose '.$visitor->header('sec-purpose'),
            ));
        }

        foreach ($this->crawlers as $bot) {
            if ($bot->isClaimedBy($visitor->userAgent)) {
                $seconds = min($this->ban->seconds ?? self::CLAIMED_CRAWLER_SECONDS, self::CLAIMED_CRAWLER_SECONDS);

                return Verdict::deny(Reason::Honeypot, sprintf('%s, claims %s unverified', $trap->path, $bot->name), ban: new BanRequest($seconds));
            }
        }

        return Verdict::deny(Reason::Honeypot, $trap->path, ban: $this->ban);
    }

    /**
     * Whether the request may be banned: it sends no Sec-Fetch header, or
     * says it is the site's own script fetching, not a prefetch.
     */
    private static function bannable(Visitor $visitor): bool
    {
        $site = $visitor->header('sec-fetch-site');
        $destination = $visitor->header('sec-fetch-dest');
        $mode = $visitor->header('sec-fetch-mode');

        if ($site === null && $destination === null && $mode === null) {
            return $visitor->header('sec-purpose') === null;
        }

        $value = static fn (?string $header): string => strtolower(trim((string) $header));

        return in_array($value($site), self::OWN, true)
            && $value($destination) === 'empty'
            && in_array($value($mode), self::SCRIPTED, true)
            && $visitor->header('sec-purpose') === null;
    }
}
