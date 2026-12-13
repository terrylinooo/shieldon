<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Throwable;

/**
 * Works out what an edge firewall should block: the site's active
 * permanent bans (RuleType::Deny rules: manual bans, with or without an
 * expiry, escalated bans, and bans a stage asked for without an expiry),
 * without the addresses EdgeSafety protects, at most $maxEntries of
 * them: the manual bans first, then the others, each most recent first,
 * so automatic bans never push an administrator's off the edge.
 *
 * A ban a stage asked for with an expiry (the honeypot's day, say) stays
 * with the firewall: it ends soon, and a flood of them would fill the
 * edge's list. Such bans are never read either: RuleRepository::edgeBans()
 * gives only the bans pushed, page by page by key, so a sync reads at
 * most what the cap lets through (and the bans excluded on the way),
 * however many automatic bans there are.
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
     * @param  int  $maxEntries  The most entries pushed to one provider; the most recent bans are kept. Keep it within the provider's own limit (docs/3.x/edge-firewalls.md).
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

        // The manual bans, then the rest; only the bans pushed are read
        // (RuleRepository::edgeBans()), page by page by key, up to the cap.
        foreach ([true, false] as $manual) {
            $after = null;

            do {
                $page = $this->rules->edgeBans($manual, self::PAGE, $after);
                $after = $page === [] ? null : $page[count($page) - 1];

                foreach ($page as $rule) {
                    if (count($entries) >= $this->maxEntries) {
                        // The rest are not examined: an upper bound of the bans
                        // the cap keeps out, without the cost of checking them.
                        $overCap = max(0, $this->rules->countEdgeBans() - $examined);

                        return new DesiredSet(array_values($entries), $excluded, $overCap);
                    }

                    $examined++;
                    $entry = $edge->normalize(EdgeEntry::fromRule($rule));

                    // A driver may merge addresses into one range.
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
        }

        return new DesiredSet(array_values($entries), $excluded);
    }

    /**
     * Whether a ban stored now goes to the edge: a permanent ban, that
     * is, not one a stage asked for with an expiry.
     */
    public static function pushes(Rule $rule): bool
    {
        return $rule->type === RuleType::Deny && ($rule->expiresAt === null || $rule->reason === Reason::ManualBan);
    }
}
