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
     * @param  array<string, int>  $excluded  Bans left out, counted by EdgeExclusion value.
     * @param  int  $overCap  Bans left out because the cap was reached: the oldest.
     */
    public function __construct(
        public array $entries,
        public array $excluded = [],
        public int $overCap = 0,
    ) {}
}
