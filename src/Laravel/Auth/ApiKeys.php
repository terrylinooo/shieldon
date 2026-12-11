<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Net\IpRange;
use Shieldon\Core\Net\IpSet;
use Shieldon\Laravel\Storage\ApiKeyStore;
use Shieldon\Laravel\Support\Options;

/**
 * The REST API's keys: who may make which, and whether a bearer token is
 * one.
 *
 * A key is "shd_" + a public id + "_" + a secret; the prefix lets secret
 * scanners spot a leaked one. The secret is shown once, when the key is
 * made, and only its SHA-256 hash is kept.
 *
 * A key's scopes are a subset of what its account holds and of what the
 * API serves (SCOPES): no key holds more than the person who made it.
 * That is checked again on every request: a key loses a scope as soon
 * as its account does, and one that never expires stops working when
 * its account is no longer an Owner. Deleting an account deletes its
 * keys (Accounts::delete()).
 */
final readonly class ApiKeys
{
    public const PREFIX = 'shd_';

    /**
     * The permissions a key can hold: those the API has an endpoint for.
     * Accounts, keys, credentials and settings changes stay in the panel,
     * where sudo mode guards them.
     */
    public const SCOPES = [
        'dashboard:view',
        'rules:view', 'rules:create', 'rules:update', 'rules:delete',
        'logs:view',
        'edge:view', 'edge:create', 'edge:delete', 'edge:sync', 'edge:test',
        'settings:view',
        'audit:view',
        'system:view',
    ];

    public const MAX_NAME = 100;

    public const MAX_ALLOWED_IPS = 50;

    /** The most bans an hour a key may be given. */
    public const MAX_BANS_PER_HOUR = 1000;

    /** Seconds between two writes of a key's last use. */
    private const TOUCH_SECONDS = 60;

    private const TOKEN = '/^shd_([a-z0-9]{16})_([A-Za-z0-9]{40})\z/';

    public function __construct(
        private ApiKeyStore $store,
        private Accounts $accounts,
        private TwoFactorPolicy $policy,
        private Config $config,
        private Clock $clock,
    ) {}

    public function scopes(): Permissions
    {
        return Permissions::of(self::SCOPES);
    }

    /**
     * The scopes $account may give a key.
     */
    public function grantable(Account $account): Permissions
    {
        return $this->scopes()->intersect($account->permissions);
    }

    /**
     * What a key may do now: its scopes, held by its account today.
     */
    public function permissions(ApiKey $key, Account $account): Permissions
    {
        return $key->scopes->intersect($this->grantable($account));
    }

    /**
     * What $key would be let do on a request now, from an allowed address:
     * nothing once it has expired, its account is gone, or it never
     * expires and the account is no longer an Owner.
     */
    public function effective(ApiKey $key, ?Account $account): Permissions
    {
        if ($account === null || $key->expired($this->now()) || ($key->expiresAt === null && ! $this->mayNeverExpire($account))) {
            return Permissions::none();
        }

        return $this->permissions($key, $account);
    }

    public function defaultDays(): int
    {
        return min($this->maxDays(), max(1, $this->options()->int('key_days', 90)));
    }

    public function maxDays(): int
    {
        return max(1, $this->options()->int('max_key_days', 365));
    }

    public function defaultRateLimit(): int
    {
        return min($this->maxRateLimit(), max(1, $this->options()->int('rate_limit', 60)));
    }

    public function maxRateLimit(): int
    {
        return max(1, $this->options()->int('max_rate_limit', 1000));
    }

    public function rateLimit(ApiKey $key): int
    {
        return min($this->maxRateLimit(), $key->rateLimit ?? $this->defaultRateLimit());
    }

    public function defaultBansPerHour(): int
    {
        return min(self::MAX_BANS_PER_HOUR, max(0, $this->options()->int('bans_per_hour', 20)));
    }

    /**
     * How many bans $key may make in an hour, on the REST API and through
     * the MCP server together.
     */
    public function bansPerHour(ApiKey $key): int
    {
        return $key->bansPerHour ?? $this->defaultBansPerHour();
    }

    /**
     * What $key may do on a REST API request: a key whose writes need a
     * person's approval only reads there, since the approval queue is the
     * MCP server's; through MCP its writes become requests instead.
     */
    public function forRest(ApiKey $key, Permissions $permissions): Permissions
    {
        if (! $key->requiresApproval) {
            return $permissions;
        }

        return Permissions::of(array_filter($permissions->toArray(), static fn (string $permission): bool => str_ends_with($permission, ':view')));
    }

    /**
     * Only Owners may make a key that never expires.
     */
    public function mayNeverExpire(Account $account): bool
    {
        return $account->role === Role::Owner;
    }

    /**
     * Make a key for $creator. $days null: it never expires.
     * $requiresApproval: its writes through MCP wait for a person's
     * approval. $bansPerHour null: shieldon.api.bans_per_hour.
     *
     * @param  iterable<mixed>  $allowedIps  Addresses and CIDR ranges; empty for any.
     * @return array{0: ApiKey, 1: string} The key and the token, which is never shown again.
     *
     * @throws ApiKeyException when the rules refuse it.
     */
    public function create(Account $creator, string $name, Permissions $scopes, ?int $days, iterable $allowedIps = [], ?int $rateLimit = null, bool $requiresApproval = false, ?int $bansPerHour = null): array
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw new ApiKeyException('name', sprintf('Name the key, in at most %d characters.', self::MAX_NAME));
        }

        if ($scopes->toArray() === []) {
            throw new ApiKeyException('scopes', 'Tick at least one scope.');
        }

        if (! $this->grantable($creator)->contains($scopes)) {
            throw new ApiKeyException('scopes', 'A key can hold only permissions you hold yourself and the API serves.');
        }

        if ($days === null && ! $this->mayNeverExpire($creator)) {
            throw new ApiKeyException('expires_in_days', 'Only Owners may make a key that never expires.');
        }

        if ($days !== null && ($days < 1 || $days > $this->maxDays())) {
            throw new ApiKeyException('expires_in_days', sprintf('A key lasts 1 to %d days.', $this->maxDays()));
        }

        if ($rateLimit !== null && ($rateLimit < 1 || $rateLimit > $this->maxRateLimit())) {
            throw new ApiKeyException('rate_limit', sprintf('The rate limit is 1 to %d requests a minute.', $this->maxRateLimit()));
        }

        if ($bansPerHour !== null && ($bansPerHour < 0 || $bansPerHour > self::MAX_BANS_PER_HOUR)) {
            throw new ApiKeyException('bans_per_hour', sprintf('A key makes 0 to %d bans an hour.', self::MAX_BANS_PER_HOUR));
        }

        $now = $this->now();
        $keyId = self::random('abcdefghijklmnopqrstuvwxyz0123456789', 16);
        $secret = self::random('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789', 40);

        $key = $this->store->insert([
            'key_id' => $keyId,
            'name' => $name,
            'user_id' => $creator->id,
            'secret_hash' => hash('sha256', $secret),
            'scopes' => $scopes,
            'allowed_ips' => self::ranges($allowedIps),
            'rate_limit' => $rateLimit,
            'expires_at' => $days === null ? null : $now + $days * 86400,
            'requires_approval' => $requiresApproval,
            'bans_per_hour' => $bansPerHour,
        ], $now);

        return [$key, self::PREFIX.$keyId.'_'.$secret];
    }

    /**
     * Whether $token is a key that may be used now, from $ip.
     */
    public function authenticate(#[SensitiveParameter] ?string $token, ?string $ip): ApiKeyCheck
    {
        if ($token === null || preg_match(self::TOKEN, $token, $parts) !== 1) {
            return ApiKeyCheck::failed(ApiKeyCheck::MALFORMED);
        }

        $found = $this->store->findByKeyId($parts[1]);

        if ($found === null) {
            return ApiKeyCheck::failed(ApiKeyCheck::UNKNOWN);
        }

        [$key, $hash] = $found;

        if (! hash_equals($hash, hash('sha256', $parts[2]))) {
            return ApiKeyCheck::failed(ApiKeyCheck::WRONG_SECRET, $key);
        }

        if ($key->expired($this->now())) {
            return ApiKeyCheck::failed(ApiKeyCheck::EXPIRED, $key);
        }

        if ($key->allowedIps !== [] && ($ip === null || ! IpSet::from($key->allowedIps)->contains($ip))) {
            return ApiKeyCheck::failed(ApiKeyCheck::ADDRESS, $key);
        }

        $account = $this->accounts->find($key->userId);

        if ($account === null) {
            return ApiKeyCheck::failed(ApiKeyCheck::NO_ACCOUNT, $key);
        }

        // Only an Owner may hold a key that never expires: one made by an
        // Owner who has since been given another role stops working.
        if ($key->expiresAt === null && ! $this->mayNeverExpire($account)) {
            return ApiKeyCheck::failed(ApiKeyCheck::NOT_OWNER, $key);
        }

        return ApiKeyCheck::passed(
            $key,
            $account,
            $this->permissions($key, $account),
            // A key does no more than its account could: one that must set
            // up a second factor first can do nothing in the panel either.
            ! $account->twoFactor && $this->policy->requires($account),
        );
    }

    /**
     * Note that $key was used just now from $ip: written at most once a
     * minute per key, unless the address changes.
     */
    public function touch(ApiKey $key, ?string $ip): void
    {
        $now = $this->now();

        if ($key->lastUsedAt === null || $now - $key->lastUsedAt >= self::TOUCH_SECONDS || $key->lastUsedIp !== $ip) {
            $this->store->touch($key->id, $now, $ip);
        }
    }

    /**
     * @return list<ApiKey>
     */
    public function all(): array
    {
        return $this->store->all();
    }

    public function find(int $id): ?ApiKey
    {
        return $this->store->find($id);
    }

    /**
     * Revoke $key: it stops working on the next request.
     */
    public function revoke(ApiKey $key): bool
    {
        return $this->store->delete($key->id);
    }

    /**
     * @param  iterable<mixed>  $entries
     * @return list<string>
     *
     * @throws ApiKeyException
     */
    private static function ranges(iterable $entries): array
    {
        $ranges = [];

        foreach ($entries as $entry) {
            if (! is_string($entry) || trim($entry) === '') {
                continue;
            }

            try {
                $range = IpRange::parse($entry);
            } catch (InvalidArgumentException) {
                throw new ApiKeyException('allowed_ips', sprintf('"%s" is not an IP address or CIDR range.', trim($entry)));
            }

            $cidr = $range->cidr();
            $ranges[$cidr] = $range->isSingleAddress() ? explode('/', $cidr, 2)[0] : $cidr;
        }

        if (count($ranges) > self::MAX_ALLOWED_IPS) {
            throw new ApiKeyException('allowed_ips', sprintf('List at most %d addresses or ranges.', self::MAX_ALLOWED_IPS));
        }

        return array_values($ranges);
    }

    private static function random(string $alphabet, int $length): string
    {
        $max = strlen($alphabet) - 1;
        $value = '';

        for ($i = 0; $i < $length; $i++) {
            $value .= $alphabet[random_int(0, $max)];
        }

        return $value;
    }

    private function options(): Options
    {
        return Options::from($this->config, 'api');
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
