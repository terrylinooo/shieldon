<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\RuleType;
use Throwable;

/**
 * Works out what an edge firewall should block: the site's active
 * permanent bans (RuleType::Deny rules: manual bans, with or without an
 * expiry, and escalated bans), most recent first, without the addresses
 * EdgeSafety protects, at most $maxEntries of them.
 *
 * Temporary bans (RuleType::TemporaryDeny) are never pushed: the
 * firewall challenges those visitors, and a CAPTCHA they solve lifts the
 * ban, which an edge that drops them would never let them reach.
 */
final readonly class DesiredBlocklist
{
    /**
     * Rules read per page.
     */
    public const PAGE = 500;

    /**
     * @param  int  $maxEntries  The most entries pushed to one provider; the most recent bans are kept. Keep it within the provider's own limit (docs/3.x/EDGE.md).
     *
     * @throws InvalidEdgeSetting when $maxEntries is below one.
     */
    public function __construct(
        private RuleRepository $rules,
        private EdgeSafety $safety = new EdgeSafety,
        private int $maxEntries = 1000,
    ) {
        if ($maxEntries < 1) {
            throw new InvalidEdgeSetting(sprintf('max_entries must be at least 1, %d given.', $maxEntries), 'max_entries');
        }
    }

    /**
     * The set $edge should hold, in its own form (EdgeBlocklist::normalize()).
     *
     * @throws Throwable when the rules cannot be read or a safety check fails: nothing is pushed then, rather than a set built on half the facts.
     */
    public function for(EdgeBlocklist $edge): DesiredSet
    {
        $entries = [];
        $excluded = [];
        $examined = 0;
        $offset = 0;

        do {
            $page = $this->rules->list(RuleType::Deny, self::PAGE, $offset);
            $offset += count($page);

            foreach ($page as $rule) {
                if (count($entries) >= $this->maxEntries) {
                    // The rest are not examined: an upper bound of the bans
                    // the cap keeps out, without the cost of checking them.
                    $overCap = max(0, $this->rules->count(RuleType::Deny) - $examined);

                    return new DesiredSet(array_values($entries), $excluded, $overCap);
                }

                $examined++;
                $entry = $edge->normalize(EdgeEntry::fromRule($rule));

                // A later page may repeat a rule when bans arrive meanwhile,
                // and a driver may merge addresses into one range.
                if ($entry !== null && isset($entries[$entry->cidr])) {
                    continue;
                }

                $why = $entry === null ? EdgeExclusion::Unsupported : $this->safety->exclusion($entry);

                if ($why !== null) {
                    $key = $why->value;
                    $excluded[$key] = ($excluded[$key] ?? 0) + 1;

                    continue;
                }

                $entries[$entry->cidr] = $entry;
            }
        } while (count($page) === self::PAGE);

        return new DesiredSet(array_values($entries), $excluded);
    }
}
