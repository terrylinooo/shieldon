<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\EdgeStateValues;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * One edge provider's blocklist, for the panel, a page at a time:
 *
 * - "held": the entries it held after its last sync, as the sync recorded
 *   them (EdgeStateRepository), each with the permanent ban it stands for
 *   and whether the next sync keeps it ("kept") or takes it off
 *   ("removing": no active permanent ban, an exclusion such as never_block,
 *   or the cap);
 * - "pending": permanent bans it does not hold yet, which the next sync
 *   adds;
 * - "excluded": permanent bans kept off it, with the EdgeExclusion value.
 *
 * Where a ban stands comes from EdgeStatus, and the cap is applied as
 * DesiredBlocklist applies it: the most recent bans first, an entry a
 * driver merged into one already counted skipped, those past the cap not
 * examined (counted in "over_cap"). So the work is bounded by the cap, as
 * a sync's is. The provider itself is never asked.
 */
final readonly class EdgeBlocklistView
{
    public const VIEWS = ['held', 'pending', 'excluded'];

    public function __construct(
        private EdgeSetup $setup,
        private EdgeStatus $status,
        private EdgeStateRepository $state,
        private RuleRepository $rules,
        private Clock $clock,
        private CacheFactory $cache,
    ) {}

    /**
     * @param  string  $view  One of VIEWS.
     * @param  string  $search  A part of an address (EdgeStateValues::search()); one no address has matches nothing.
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function page(string $name, string $view, string $search, int $page, int $perPage): array
    {
        $now = $this->clock->now();
        $search = EdgeStateValues::search($search);
        $offset = ($page - 1) * $perPage;
        $settings = $this->setup->settings();
        $cap = Options::of($settings, 'edge')->int('max_entries', 1000);

        // The held entries of this page, matched to their bans below.
        $held = $view === 'held' && $search !== null ? array_fill_keys($this->state->entries($name, $search, $perPage, $offset), null) : [];
        $total = $view === 'held' && $search !== null ? $this->state->countEntries($name, $search) : 0;
        $items = [];
        $counts = ['held' => $this->state->countEntries($name), 'pending' => 0, 'excluded' => 0, 'removing' => 0];
        $seen = [];
        $keptHeld = 0;
        $examined = 0;
        $overCap = 0;

        // The bans the sync pushes, in its order (DesiredBlocklist::for()):
        // the manual bans, then the rest. A ban a stage asked for with an
        // expiry is never pushed, so it waits for nothing here.
        foreach ([true, false] as $manual) {
            $after = null;

            do {
                $rules = $this->rules->edgeBans($manual, DesiredBlocklist::PAGE, $after);
                $after = $rules === [] ? null : $rules[count($rules) - 1];
                $states = $this->status->forProvider($name, $rules);

                foreach ($rules as $rule) {
                    if (count($seen) >= $cap) {
                        $overCap = max(0, $this->rules->countEdgeBans() - $examined);

                        break 3;
                    }

                    $examined++;
                    ['held' => $isHeld, 'reason' => $reason, 'cidr' => $cidr] = $states[$rule->ip];

                    // A ban whose entry the provider holds for an earlier one.
                    if ($cidr !== null && isset($seen[$cidr])) {
                        continue;
                    }

                    if ($cidr !== null && array_key_exists($cidr, $held)) {
                        $held[$cidr] = [$rule, $reason];
                    }

                    $status = match (true) {
                        $reason !== null => 'excluded',
                        $isHeld => 'held',
                        default => 'pending',
                    };

                    if ($reason === null) {
                        $seen[(string) $cidr] = true;
                    }

                    if ($status === 'held') {
                        $keptHeld++;

                        continue;
                    }

                    $counts[$status]++;

                    if ($status === $view && $search !== null && ($search === '' || str_contains((string) ($cidr ?? $rule->ip), $search))) {
                        if ($total >= $offset && count($items) < $perPage) {
                            $items[] = self::item($cidr ?? $rule->ip, $status, $reason, $rule, $now);
                        }

                        $total++;
                    }
                }
            } while (count($rules) === DesiredBlocklist::PAGE);
        }

        foreach ($held as $cidr => $match) {
            $items[] = $this->heldItem((string) $cidr, $match, $now);
        }

        $counts['removing'] = max(0, $counts['held'] - $keptHeld);
        $sync = array_values(array_filter($this->state->syncs(), static fn (EdgeSyncRecord $record): bool => $record->name === $name))[0] ?? null;

        return [
            'data' => $items,
            'meta' => [
                ...Json::paging($total, $page, $perPage),
                'name' => $name,
                'provider' => $sync->provider ?? EdgeSetup::DRIVERS[$name] ?? $name,
                'view' => $view,
                'counts' => $counts,
                'over_cap' => $overCap,
                'max_entries' => $cap,
                'dry_run' => Options::of($settings, 'edge')->bool('dry_run', false),
                'sync_on_change' => Options::of($settings, 'edge')->bool('sync_on_change', true),
                'sync_queued' => $this->queued(),
                'sync' => $sync === null ? null : Json::edgeSync($sync),
            ],
        ];
    }

    /**
     * Whether a sync is queued and has not started (QueueEdgeSync::PENDING).
     */
    private function queued(): bool
    {
        try {
            return $this->cache->store()->has(QueueEdgeSync::PENDING);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * A held entry: kept when it stands for a ban the next sync pushes,
     * removing otherwise, with why.
     *
     * @param  array{Rule, ?string}|null  $match  The ban examined for it, and why it is kept off.
     * @return array<string, mixed>
     */
    private function heldItem(string $cidr, ?array $match, DateTimeImmutable $now): array
    {
        if ($match !== null) {
            [$rule, $reason] = $match;

            return self::item($cidr, $reason === null ? 'kept' : 'removing', $reason, $rule, $now);
        }

        // Not among the bans examined: a ban past the cap, or none at all.
        $entry = new EdgeEntry($cidr);
        $rule = $entry->isSingleAddress() ? $this->rules->find($entry->notation()) : null;

        return $rule !== null && DesiredBlocklist::pushes($rule)
            ? self::item($cidr, 'removing', 'over_cap', $rule, $now)
            : self::item($cidr, 'removing', 'no_ban', null, $now);
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $cidr, string $status, ?string $reason, ?Rule $rule, DateTimeImmutable $now): array
    {
        return [
            'cidr' => $cidr,
            'address' => (new EdgeEntry($cidr))->notation(),
            'status' => $status,
            'reason' => $reason,
            'rule' => $rule === null ? null : Json::rule($rule, $now),
        ];
    }
}
