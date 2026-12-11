<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;

/**
 * What the edge sync last did, kept for an admin screen and health
 * checks: the last run of each provider (EdgeSyncRecord) and the entries
 * each provider held after it, so a ban can be shown as at the edge or
 * not yet.
 *
 * It is a record, never a source: EdgeSync always reads the provider
 * itself, so a store that lost this state only shows less until the next
 * run.
 */
interface EdgeStateRepository
{
    /**
     * Keep $result as its provider's last run, at $at, and, when
     * $result->held is known, the entries it held after it in place of
     * those recorded before. A run whose list could not be read keeps the
     * entries recorded before: they are the last ones known. A dry run
     * changed nothing and is not recorded.
     *
     * @throws InvalidArgumentException when the provider's name is longer than EdgeStateValues::MAX_NAME.
     */
    public function record(EdgeSyncResult $result, DateTimeImmutable $at): void;

    /**
     * The last run of each provider, by name.
     *
     * @return list<EdgeSyncRecord>
     */
    public function syncs(): array;

    /**
     * Which providers held each of $cidrs (canonical, EdgeEntry::$cidr)
     * after their last run. CIDRs no provider held are left out.
     *
     * @param  list<string>  $cidrs
     * @return array<string, list<string>> Provider names, sorted, keyed by CIDR.
     */
    public function holders(array $cidrs): array;

    /**
     * Forget every provider but $names, such as one taken out of the
     * configuration.
     *
     * @param  list<string>  $names
     */
    public function keepOnly(array $names): void;
}
