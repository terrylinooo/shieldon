<?php

declare(strict_types=1);

namespace Shieldon\Core\Http;

use Shieldon\Core\Enums\TrustedEdge;

/**
 * The address ranges an edge network connects to the site from, as
 * EdgeRanges loaded them.
 */
final readonly class ProxyRanges
{
    /**
     * @param  list<string>  $ranges  Canonical CIDR ranges.
     * @param  string  $updated  When the provider published them, as a date ("2026-12-11").
     * @param  string  $source  Where they were taken from: a URL.
     * @param  bool  $refreshed  Whether they come from a refreshed file rather than the ones Shieldon ships.
     * @param  ?string  $problem  Why a refreshed file was not used, when there is one that could not be read.
     * @param  ?string  $edited  When an administrator last changed the ranges by hand, as a date; null when they are the provider's list as it was taken.
     */
    public function __construct(
        public TrustedEdge $edge,
        public array $ranges,
        public string $updated,
        public string $source,
        public bool $refreshed = false,
        public ?string $problem = null,
        public ?string $edited = null,
    ) {}
}
