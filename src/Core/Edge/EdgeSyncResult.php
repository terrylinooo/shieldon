<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * How one provider's sync went, or would go in a dry run.
 *
 * $toAdd and $toRemove are the difference found between what the
 * provider should hold and what it held, and $duplicates the items it
 * held twice for one entry, which are removed too; $added and $removed
 * (duplicates included) count what was applied, in batches, before any
 * failure. $error is safe to log and to show (EdgeLog::describe()); a
 * provider that failed is left as the applied batches made it, and the
 * next run carries on from there.
 *
 * Once the cap is reached the older bans are not examined, so $excluded
 * counts only the bans examined, and $overCap is an upper bound: some of
 * those bans would have been left out anyway (reserved, allowed, ...).
 *
 * $held is what the provider holds after the run as far as the sync
 * knows: what it read, with the batches that went through applied (a dry
 * run applies none). It is null when the list could not be read.
 */
final readonly class EdgeSyncResult
{
    /**
     * @param  string  $name  The provider's name in EdgeSync ("cloudflare").
     * @param  string  $provider  The service ("Cloudflare").
     * @param  list<EdgeEntry>  $toAdd
     * @param  list<EdgeEntry>  $toRemove
     * @param  int  $unchanged  Entries the provider held already and keeps.
     * @param  array<string, int>  $excluded  Bans left out, by EdgeExclusion value.
     * @param  int  $overCap  Bans past the cap, not examined: at most this many were left out for the cap.
     * @param  int  $duplicates  Items the provider held twice for one entry.
     * @param  list<string>|null  $held  The canonical CIDRs (EdgeEntry::$cidr) the provider holds after the run, or null when unknown.
     */
    public function __construct(
        public string $name,
        public string $provider,
        public bool $dryRun,
        public array $toAdd = [],
        public array $toRemove = [],
        public int $added = 0,
        public int $removed = 0,
        public int $unchanged = 0,
        public array $excluded = [],
        public int $overCap = 0,
        public int $duplicates = 0,
        public ?string $error = null,
        public ?array $held = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->error === null;
    }

    /**
     * One line for a log or a console: "cloudflare (Cloudflare): 2 added,
     * 1 removed, 40 unchanged; 2 duplicate items; left out: 1 reserved;
     * at most 3 over the cap".
     */
    public function summary(): string
    {
        $counts = $this->dryRun
            ? sprintf('dry run, would add %d and remove %d, %d unchanged', count($this->toAdd), count($this->toRemove), $this->unchanged)
            : sprintf('%d added, %d removed, %d unchanged', $this->added, $this->removed, $this->unchanged);

        if ($this->duplicates > 0) {
            $counts .= sprintf('; %d duplicate items', $this->duplicates);
        }

        if ($this->excluded !== []) {
            $parts = [];

            foreach ($this->excluded as $why => $count) {
                $parts[] = $count.' '.$why;
            }

            $counts .= '; left out: '.implode(', ', $parts);
        }

        if ($this->overCap > 0) {
            $counts .= sprintf('; at most %d over the cap', $this->overCap);
        }

        if ($this->error !== null) {
            $counts .= '; failed: '.$this->error;
        }

        return sprintf('%s (%s): %s', $this->name, $this->provider, $counts);
    }
}
