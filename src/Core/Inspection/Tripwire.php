<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Rules\TrustedBot;

/**
 * What a request for a URL no visitor of the site asks for gets: a deny,
 * and a ban (a BanRequest) when the client made the request on its own.
 * The stages that guard such URLs share it: the honeypot (decoy URLs
 * hidden in the site's scripts) and the scanner probes (paths
 * vulnerability scanners try, such as /.env or /wp-login.php).
 *
 * Such URLs are public, so a request a browser makes for another site is
 * denied but not banned by default: anyone could put the URL in an <img>
 * or a link on their page and have its visitors banned. A browser says
 * where a request comes from (Sec-Fetch-Site), what it is for
 * (Sec-Fetch-Dest), how it is made (Sec-Fetch-Mode) and whether it is a
 * prefetch (Sec-Purpose). bannable() bans:
 *
 * - a request without any Sec-Fetch header (scanners, scripts and
 *   command-line clients), unless it is a prefetch;
 * - a script's fetch from the site itself: Site same-origin or none,
 *   Dest empty, Mode cors or same-origin, and no Sec-Purpose. That leaves
 *   out an <a ping> or a <link rel=prefetch> on the site's own pages
 *   (Mode no-cors, or a Sec-Purpose), which a sanitizer letting users
 *   post HTML might allow;
 * - with $banCrossSite, also any request that says it was made for
 *   another site (Site cross-site) or another origin of the same site
 *   (same-site), whatever its Dest, Mode and Sec-Purpose.
 *
 * $banCrossSite is the trade-off between the two ways the headers can be
 * turned. They are the client's word: off (the default), a scanner that
 * sends Sec-Fetch-Site: cross-site with every request is never banned,
 * though each of its requests is still denied and logged. On, that
 * scanner is banned, and so is every visitor of a page that embeds the
 * URL (an <img>, a link ping, a prefetch), on any site. A browser too old
 * to send the headers (before 2023 for Safari) is banned either way.
 *
 * The switch catches only a naive scanner that forges cross-site. One
 * that sends what a typed address sends (Sec-Fetch-Site: none,
 * Sec-Fetch-Dest: document, Sec-Fetch-Mode: navigate) is denied and
 * logged but never banned, whatever $banCrossSite says: a person typing
 * or pasting the URL sends the same, and is not banned for it.
 *
 * A client that claims to be one of $crawlers (by its user agent) but
 * reached the stage unverified (the trusted crawlers' DNS lookup budget
 * was spent, or the lookup failed) is banned for CLAIMED_CRAWLER_SECONDS
 * at most, so a real crawler is not shut out for long and a scanner
 * borrowing its name still is. Pass crawlers only when the trusted
 * crawlers' stage runs above the stage and denies impostors: otherwise
 * anyone may claim a name.
 *
 * Neither the stage nor this stores anything: the Firewall stores the
 * ban (RequestedBans), which also keeps internal addresses and manual
 * bans out of it.
 */
final readonly class Tripwire
{
    /** The longest ban of a client that claims to be a trusted crawler. */
    public const CLAIMED_CRAWLER_SECONDS = 600;

    /** The Sec-Fetch-Site values of a request a site's own script, or the visitor, made. */
    private const OWN = ['same-origin', 'none'];

    /** The Sec-Fetch-Mode values of a script's fetch() or XMLHttpRequest. */
    private const SCRIPTED = ['cors', 'same-origin'];

    /** The Sec-Fetch-Site values of a request made for another site, or another origin of it. */
    private const OTHER_SITE = ['cross-site', 'same-site'];

    /**
     * @var list<TrustedBot>
     */
    public array $crawlers;

    /**
     * @param  BanRequest  $ban  The ban a bannable request asks for.
     * @param  iterable<mixed>  $crawlers  TrustedBot instances whose unverified claim gets a short ban only; none by default.
     * @param  bool  $banCrossSite  Whether a request made for another site bans too (see the class).
     *
     * @throws InvalidArgumentException when a crawler is not a TrustedBot.
     */
    public function __construct(
        public BanRequest $ban,
        iterable $crawlers = [],
        public bool $banCrossSite = false,
    ) {
        $list = [];

        foreach ($crawlers as $bot) {
            if (! $bot instanceof TrustedBot) {
                throw new InvalidArgumentException(sprintf('Trusted crawlers must be %s instances.', TrustedBot::class));
            }

            $list[] = $bot;
        }

        $this->crawlers = $list;
    }

    /**
     * The verdict for a request that tripped the wire: a deny for $reason
     * saying $detail, with the ban when the request is bannable.
     */
    public function trip(Visitor $visitor, Reason $reason, string $detail): Verdict
    {
        if (! self::bannable($visitor, $this->banCrossSite)) {
            return Verdict::deny($reason, sprintf('%s, %s: a browser\'s request, not banned', $detail, self::headers($visitor)));
        }

        foreach ($this->crawlers as $bot) {
            if ($bot->isClaimedBy($visitor->userAgent)) {
                $seconds = min($this->ban->seconds ?? self::CLAIMED_CRAWLER_SECONDS, self::CLAIMED_CRAWLER_SECONDS);

                return Verdict::deny(
                    $reason,
                    sprintf('%s, claims %s unverified', $detail, $bot->name),
                    ban: new BanRequest($seconds, $this->ban->after, $this->ban->within),
                );
            }
        }

        return Verdict::deny($reason, $detail, ban: $this->ban);
    }

    /**
     * Whether the request may be banned: it sends no Sec-Fetch header and
     * is no prefetch, or says it is the site's own script fetching, not a
     * prefetch, or (with $banCrossSite) says it was made for another site.
     */
    public static function bannable(Visitor $visitor, bool $banCrossSite = false): bool
    {
        $site = $visitor->header('sec-fetch-site');
        $destination = $visitor->header('sec-fetch-dest');
        $mode = $visitor->header('sec-fetch-mode');
        $prefetch = $visitor->header('sec-purpose') !== null;

        if ($site === null && $destination === null && $mode === null) {
            return ! $prefetch;
        }

        if ($banCrossSite && in_array(self::value($site), self::OTHER_SITE, true)) {
            return true;
        }

        return in_array(self::value($site), self::OWN, true)
            && self::value($destination) === 'empty'
            && in_array(self::value($mode), self::SCRIPTED, true)
            && ! $prefetch;
    }

    /**
     * The Sec-Fetch headers as the log shows them: "-" for one not sent.
     */
    private static function headers(Visitor $visitor): string
    {
        return sprintf(
            'Sec-Fetch-Site %s, Sec-Fetch-Dest %s, Sec-Fetch-Mode %s%s',
            $visitor->header('sec-fetch-site') ?? '-',
            $visitor->header('sec-fetch-dest') ?? '-',
            $visitor->header('sec-fetch-mode') ?? '-',
            $visitor->header('sec-purpose') === null ? '' : ', Sec-Purpose '.$visitor->header('sec-purpose'),
        );
    }

    private static function value(?string $header): string
    {
        return strtolower(trim((string) $header));
    }
}
