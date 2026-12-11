<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Core\Access\Permissions;
use Shieldon\Laravel\Auth\ApiKey;

/**
 * The REST API's keys, in the "api_keys" table (shieldon_api_keys).
 * Keys belong to the panel's accounts (AccountStore), so the store is
 * Laravel's own too; ApiKeys holds the rules about them. The secret
 * goes in already hashed and comes out only through secretHash().
 */
final readonly class ApiKeyStore
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_api_keys',
    ) {}

    /**
     * @param  array{key_id: string, name: string, user_id: int, secret_hash: string, scopes: Permissions, allowed_ips: list<string>, rate_limit: ?int, expires_at: ?int, requires_approval: bool, bans_per_hour: ?int}  $key
     */
    public function insert(array $key, int $now): ApiKey
    {
        $id = (int) $this->query()->insertGetId([
            'key_id' => $key['key_id'],
            'name' => $key['name'],
            'user_id' => $key['user_id'],
            'secret_hash' => $key['secret_hash'],
            'scopes' => json_encode($key['scopes']->toArray(), JSON_THROW_ON_ERROR),
            'allowed_ips' => $key['allowed_ips'] === [] ? null : json_encode($key['allowed_ips'], JSON_THROW_ON_ERROR),
            'rate_limit' => $key['rate_limit'],
            'expires_at' => $key['expires_at'],
            'requires_approval' => $key['requires_approval'],
            'bans_per_hour' => $key['bans_per_hour'],
            'created_at' => $now,
        ]);

        return new ApiKey(
            $id, $key['key_id'], $key['name'], $key['user_id'], $key['scopes'], $key['allowed_ips'], $key['rate_limit'], $key['expires_at'], null, null, $now,
            $key['requires_approval'], $key['bans_per_hour'],
        );
    }

    public function find(int $id): ?ApiKey
    {
        $row = $this->query()->where('id', $id)->first();

        return $row === null ? null : $this->fromRow($row);
    }

    /**
     * The key and its secret's hash, by the key's public id.
     *
     * @return array{0: ApiKey, 1: string}|null
     */
    public function findByKeyId(string $keyId): ?array
    {
        $row = $this->query()->where('key_id', $keyId)->first();

        if ($row === null) {
            return null;
        }

        /** @var object{secret_hash: string} $row */
        return [$this->fromRow($row), $row->secret_hash];
    }

    /**
     * Every key, newest first.
     *
     * @return list<ApiKey>
     */
    public function all(): array
    {
        return array_values($this->query()->orderByDesc('created_at')->orderByDesc('id')->get()->map($this->fromRow(...))->all());
    }

    public function delete(int $id): bool
    {
        return $this->query()->where('id', $id)->delete() === 1;
    }

    /**
     * Delete the keys $userId made, and return them: when an account is
     * deleted, so that no key outlives it, whatever id a later account
     * is given.
     *
     * @return list<ApiKey>
     */
    public function deleteForAccount(int $userId): array
    {
        $keys = array_values($this->query()->where('user_id', $userId)->orderBy('id')->get()->map($this->fromRow(...))->all());
        $this->query()->where('user_id', $userId)->delete();

        return $keys;
    }

    public function touch(int $id, int $now, ?string $ip): void
    {
        $this->query()->where('id', $id)->update(['last_used_at' => $now, 'last_used_ip' => $ip]);
    }

    private function fromRow(object $row): ApiKey
    {
        /** @var object{id: int|string, key_id: string, name: string, user_id: int|string, scopes: string, allowed_ips: ?string, rate_limit: int|string|null, expires_at: int|string|null, last_used_at: int|string|null, last_used_ip: ?string, created_at: int|string, requires_approval: bool|int|string, bans_per_hour: int|string|null} $row */
        $scopes = json_decode($row->scopes, true);
        $ips = json_decode($row->allowed_ips ?? '[]', true);

        return new ApiKey(
            id: (int) $row->id,
            keyId: $row->key_id,
            name: $row->name,
            userId: (int) $row->user_id,
            scopes: Permissions::lenient(is_array($scopes) ? $scopes : []),
            allowedIps: is_array($ips) ? array_values(array_filter($ips, is_string(...))) : [],
            rateLimit: $row->rate_limit === null ? null : (int) $row->rate_limit,
            expiresAt: $row->expires_at === null ? null : (int) $row->expires_at,
            lastUsedAt: $row->last_used_at === null ? null : (int) $row->last_used_at,
            lastUsedIp: $row->last_used_ip,
            createdAt: (int) $row->created_at,
            requiresApproval: (bool) $row->requires_approval,
            bansPerHour: $row->bans_per_hour === null ? null : (int) $row->bans_per_hour,
        );
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
