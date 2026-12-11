<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Shieldon\Core\Access\Permissions;

/**
 * A key of the REST API, as ApiKeyStore reads it. It holds no secret:
 * only the hash of the secret is stored, read only where a key is
 * checked.
 */
final readonly class ApiKey
{
    /**
     * @param  list<string>  $allowedIps  Addresses and CIDR ranges the key may be used from; empty for any.
     */
    public function __construct(
        public int $id,
        /** The public part of the key, after "shd_": how it is found and named in the audit log. */
        public string $keyId,
        public string $name,
        /** The account that made it. */
        public int $userId,
        public Permissions $scopes,
        public array $allowedIps,
        /** Requests a minute; null for shieldon.api.rate_limit. */
        public ?int $rateLimit,
        public ?int $expiresAt,
        public ?int $lastUsedAt,
        public ?string $lastUsedIp,
        public int $createdAt,
        /** Its writes through the MCP server wait for a person's approval; on the REST API it only reads. */
        public bool $requiresApproval = false,
        /** Bans an hour; null for shieldon.api.bans_per_hour. */
        public ?int $bansPerHour = null,
    ) {}

    public function expired(int $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }

    /**
     * What a key looks like without its secret, to tell keys apart.
     */
    public function prefix(): string
    {
        return ApiKeys::PREFIX.$this->keyId;
    }
}
