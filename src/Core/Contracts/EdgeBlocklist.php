<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSyncFailed;

/**
 * An edge firewall's list of blocked addresses (a Cloudflare IP list, an
 * AWS WAF IP set, ...), which Shieldon owns: EdgeSync makes it hold the
 * site's bans and nothing else, so give it a list of its own.
 *
 * A driver only reads and changes the list. What goes on it, the safety
 * exclusions, the cap and the batching are EdgeSync's.
 */
interface EdgeBlocklist
{
    /**
     * The service, for messages: "Cloudflare".
     */
    public function provider(): string;

    /**
     * The most entries one apply() call may add and remove together, at
     * least one.
     */
    public function batchSize(): int;

    /**
     * $entry as the provider stores it, or null when it cannot hold it (a
     * range wider than the provider allows). Entries that come out the
     * same are merged; the result is checked against the safety
     * exclusions again, so a driver that widens an address to a range
     * never blocks a protected address with it.
     */
    public function normalize(EdgeEntry $entry): ?EdgeEntry;

    /**
     * Everything the list holds now. An item that comes out as an entry
     * already read goes to EdgeSet::duplicates() by its id, so it can be
     * removed.
     *
     * @throws EdgeSyncFailed
     */
    public function read(): EdgeSet;

    /**
     * Add $add, remove $remove (entries of $current) and the items of
     * $current->duplicates(), at most batchSize() together, and return
     * the set after the change (EdgeSet::with(), which drops the
     * duplicates). EdgeSync sends duplicates in batches of their own.
     *
     * @param  list<EdgeEntry>  $add
     * @param  list<EdgeEntry>  $remove
     *
     * @throws EdgeSyncFailed
     */
    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet;
}
