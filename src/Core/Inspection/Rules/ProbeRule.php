<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Tripwire;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Probes\ProbeCatalogue;

/**
 * Denies a request for a path vulnerability scanners try (/.env, /.git/,
 * /wp-login.php, /phpmyadmin/, /backup.sql, /shell.php...), whatever the
 * method, and asks for a ban of the client that keeps doing it.
 *
 * The paths are the catalogue's (ProbeCatalogue): the groups the
 * platform's configuration switches on, the administrator's own patterns
 * and exceptions. A path the app serves is never a probe, whatever a
 * pattern says: with $routes, a request a route of the app answers (not a
 * fallback, not a catch-all) passes. Without it, only the exceptions say
 * which paths are the app's.
 *
 * Each probe is denied. The ban waits for $banAfter probes from the
 * client within $banWindow seconds (BanRequest::waitingFor(), counted by
 * RequestedBans over the current window and the one before, an IPv6
 * client by its network): a person who follows one stale link, or types
 * one wrong address, is not banned, while a scanner tries dozens of
 * paths in a minute. The ban lasts $banSeconds (null for good). The rest
 * is the honeypot's (Tripwire): a browser's request made for another
 * site (an <img> on someone else's page pointing at /.env) is denied but
 * not banned unless $banCrossSite, a scanner sending the headers of a
 * typed address is denied but never banned, an unverified client
 * claiming one of $crawlers is banned for 10 minutes at most, and the
 * Firewall never bans an internal address nor replaces a manual ban.
 *
 * Run it after the stages that allow (the IP allow list, the stored
 * rules, the trusted crawlers), as the honeypot: who they let in skips
 * it. Cost: a hash lookup per segment of the path for the patterns
 * with a star-free segment, a Glob match of each pattern with a star in
 * every segment (about 30 in DefaultCatalogue), and a route
 * lookup only for a path a pattern matches.
 */
final readonly class ProbeRule implements DescribedStage
{
    private Tripwire $tripwire;

    /**
     * @param  ProbeCatalogue  $catalogue  The groups switched on, the administrator's patterns and exceptions.
     * @param  int|null  $banSeconds  How long a client that keeps probing is banned; null for good.
     * @param  int  $banAfter  How many probes from one client within $banWindow seconds ban it; 1 bans at the first.
     * @param  int  $banWindow  The window the probes are counted in, in seconds.
     * @param  iterable<mixed>  $crawlers  TrustedBot instances whose unverified claim gets a short ban only (Tripwire); none by default.
     * @param  bool  $banCrossSite  Whether a browser's request made for another site bans too (Tripwire).
     * @param  AppRoutes|null  $routes  The app's routes, which win over any pattern.
     *
     * @throws InvalidArgumentException when a ban setting is out of range or a crawler is not a TrustedBot.
     */
    public function __construct(
        private ProbeCatalogue $catalogue,
        ?int $banSeconds = 86400,
        int $banAfter = 3,
        int $banWindow = 600,
        iterable $crawlers = [],
        bool $banCrossSite = false,
        private ?AppRoutes $routes = null,
    ) {
        $this->tripwire = new Tripwire(new BanRequest($banSeconds, $banAfter, $banWindow), $crawlers, $banCrossSite);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'probes',
            name: 'Scanner probes',
            description: 'Denies a request for a path vulnerability scanners try (.env and other dotfiles, WordPress, phpMyAdmin, backups, web shells and more, in groups you switch on), whatever the method, when no route of your app answers it: your own routes always win. After 3 such requests within 10 minutes (by default) the address is banned for a day. A browser\'s request made for another site, such as an image on someone else\'s page, is denied but not banned unless you switch that on. Keep it below the IP allow list, the stored rules and the trusted crawlers, which let their visitors skip it. Checked in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['probes.'],
            bans: true,
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $match = $this->catalogue->find($visitor->normalizedPath);

        if ($match === null || ! $match->isProbe() || $this->routes?->answering($visitor) !== null) {
            return null;
        }

        return $this->tripwire->trip($visitor, Reason::ScanProbe, sprintf('%s (%s: %s)', $match->path, $match->group, $match->pattern));
    }
}
