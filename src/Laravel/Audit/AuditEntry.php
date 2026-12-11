<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

/**
 * One entry of the audit log, as AuditStore reads it. "before" and
 * "after" hold what changed, with every secret left out (AuditTrail).
 */
final readonly class AuditEntry
{
    /**
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    public function __construct(
        public int $id,
        public AuditActor $actor,
        public string $event,
        public string $resource,
        public ?string $target,
        public ?array $before,
        public ?array $after,
        public ?string $ip,
        public ?string $userAgent,
        public int $createdAt,
    ) {}
}
