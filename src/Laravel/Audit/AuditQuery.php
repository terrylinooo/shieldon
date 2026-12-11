<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

/**
 * Which audit log entries to read: each filter is optional. "actor"
 * matches part of the name an entry was recorded under; "since" is
 * inclusive and "until" exclusive, in Unix seconds.
 */
final readonly class AuditQuery
{
    public function __construct(
        public ?string $actor = null,
        public ?string $resource = null,
        public ?string $event = null,
        public ?int $since = null,
        public ?int $until = null,
        public int $limit = 25,
        public int $offset = 0,
    ) {}
}
