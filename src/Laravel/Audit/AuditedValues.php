<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\ApiKey;

/**
 * What the audit log keeps of a rule or an account, in one place for
 * every entry point that records them: the panel, the artisan commands,
 * the REST API and, later, MCP. Never a secret.
 */
final class AuditedValues
{
    /**
     * @return array{type: string, reason: string, expires_at: ?string}
     */
    public static function rule(Rule $rule): array
    {
        return [
            'type' => $rule->type->value,
            'reason' => $rule->reason->value,
            'expires_at' => $rule->expiresAt === null
                ? null
                : DateTimeImmutable::createFromInterface($rule->expiresAt)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
        ];
    }

    /**
     * A key without its secret, which is never stored anyway.
     *
     * @return array{name: string, account: int, scopes: list<string>, expires_at: ?string, allowed_ips: list<string>, rate_limit: ?int, requires_approval: bool, bans_per_hour: ?int}
     */
    public static function apiKey(ApiKey $key): array
    {
        return [
            'name' => $key->name,
            'account' => $key->userId,
            'scopes' => $key->scopes->toArray(),
            'expires_at' => $key->expiresAt === null ? null : gmdate(DATE_ATOM, $key->expiresAt),
            'allowed_ips' => $key->allowedIps,
            'rate_limit' => $key->rateLimit,
            'requires_approval' => $key->requiresApproval,
            'bans_per_hour' => $key->bansPerHour,
        ];
    }

    /**
     * @return array{name: string, role: string, permissions: list<string>}
     */
    public static function account(Account $account): array
    {
        return [
            'name' => $account->name,
            'role' => $account->role->value,
            'permissions' => $account->permissions->toArray(),
        ];
    }
}
