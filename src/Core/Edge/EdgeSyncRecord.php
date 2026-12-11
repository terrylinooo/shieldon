<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use DateTimeImmutable;
use Shieldon\Core\Clock\Timestamp;

/**
 * The last sync of one edge provider, as an EdgeStateRepository keeps it
 * for an admin screen or a health check: when it ran, what it changed and
 * whether it failed. The difference itself is not kept.
 */
final readonly class EdgeSyncRecord
{
    public DateTimeImmutable $syncedAt;

    /**
     * @param  string  $name  The provider's name in EdgeSync ("cloudflare").
     * @param  string  $provider  The service ("Cloudflare").
     * @param  array<string, int>  $excluded  Bans left out, by EdgeExclusion value.
     * @param  ?string  $error  Safe to show (EdgeLog::describe()); null when the run succeeded.
     * @param  ?int  $held  Entries the provider holds after the run, or null when its list could not be read.
     */
    public function __construct(
        public string $name,
        public string $provider,
        DateTimeImmutable $syncedAt,
        public int $added = 0,
        public int $removed = 0,
        public int $unchanged = 0,
        public int $duplicates = 0,
        public array $excluded = [],
        public int $overCap = 0,
        public ?string $error = null,
        public ?int $held = null,
    ) {
        $this->syncedAt = Timestamp::truncate($syncedAt);
    }

    public static function fromResult(EdgeSyncResult $result, DateTimeImmutable $at): self
    {
        return new self(
            $result->name,
            $result->provider,
            $at,
            $result->added,
            $result->removed,
            $result->unchanged,
            $result->duplicates,
            $result->excluded,
            $result->overCap,
            $result->error,
            $result->held === null ? null : count($result->held),
        );
    }

    public function succeeded(): bool
    {
        return $this->error === null;
    }
}
