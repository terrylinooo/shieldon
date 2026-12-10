<?php

declare(strict_types=1);

namespace Shieldon\Core\Logs;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Storage\Paging;

/**
 * Which log entries to read, and which page of them.
 *
 * Every filter is optional. `since` is inclusive and `until` exclusive, to
 * the second.
 */
final readonly class LogQuery
{
    public ?string $ip;

    public ?DateTimeImmutable $since;

    public ?DateTimeImmutable $until;

    /**
     * @throws InvalidArgumentException when the IP is not valid, the limit is
     *                                  not between 1 and Paging::MAX_LIMIT or the offset is negative.
     */
    public function __construct(
        ?string $ip = null,
        public ?Action $action = null,
        public ?Reason $reason = null,
        ?DateTimeImmutable $since = null,
        ?DateTimeImmutable $until = null,
        public int $limit = 50,
        public int $offset = 0,
    ) {
        $this->ip = $ip === null ? null : (IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip)));

        $this->since = $since === null ? null : Timestamp::truncate($since);
        $this->until = $until === null ? null : Timestamp::truncate($until);

        Paging::assert($limit, $offset);
    }

    /**
     * Whether an entry passes the filters. Stores that cannot filter in
     * their query language use this.
     */
    public function matches(LogEntry $entry): bool
    {
        $at = $entry->occurredAt->getTimestamp();

        return ($this->ip === null || $this->ip === $entry->ip)
            && ($this->action === null || $this->action === $entry->action)
            && ($this->reason === null || $this->reason === $entry->reason)
            && ($this->since === null || $at >= $this->since->getTimestamp())
            && ($this->until === null || $at < $this->until->getTimestamp());
    }
}
