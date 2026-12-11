<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApprovalStatus;

/**
 * A change an API key asked for through the MCP server, waiting for a
 * person to approve or reject it, or decided already (ApprovalStore).
 * It names the key by its public id and copies its name, so it still
 * reads after the key is revoked.
 */
final readonly class Approval
{
    /**
     * @param  array<string, mixed>  $arguments  As AgentWrites::arguments() made them.
     * @param  array<string, mixed>|null  $result  What was done, or why it failed.
     */
    public function __construct(
        public int $id,
        /** The key's row. */
        public int $apiKeyId,
        /** The key's public id, after "shd_". */
        public string $keyId,
        public string $keyName,
        /** The key's account. */
        public int $userId,
        public AgentWrite $write,
        public array $arguments,
        /** Why the agent asked, in its own words. */
        public ?string $note,
        /** As stored: never Expired. */
        public ApprovalStatus $status,
        public ?array $result,
        public ?string $ip,
        public ?string $userAgent,
        public ?string $decidedById,
        public ?string $decidedByName,
        public ?int $decidedAt,
        public int $expiresAt,
        public int $createdAt,
    ) {}

    /**
     * Where it stands at $now: a pending request past its expiry has expired.
     */
    public function state(int $now): ApprovalStatus
    {
        return $this->status === ApprovalStatus::Pending && $this->expiresAt <= $now ? ApprovalStatus::Expired : $this->status;
    }
}
