<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * What one edge firewall should hold, as DesiredBlocklist worked it out.
 */
final readonly class DesiredSet
{
    /**
     * @param  list<EdgeEntry>  $entries  Most recent bans first, as the provider stores them, at most the cap.
     * @param  array<string, int>  $excluded  Bans left out, counted by EdgeExclusion value; once the cap is reached, of the bans examined only.
     * @param  int  $overCap  The oldest bans, past the cap and not examined: an upper bound of those left out for the cap, as some would have been excluded anyway.
     */
    public function __construct(
        public array $entries,
        public array $excluded = [],
        public int $overCap = 0,
    ) {}
}
