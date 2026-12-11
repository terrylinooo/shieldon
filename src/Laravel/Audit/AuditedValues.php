<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

use DateTimeImmutable;
use DateTimeZone;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Auth\Account;

/**
 * What the audit log keeps of a rule or an account, in one place for
 * every entry point that records them: the panel, the artisan commands
 * and, later, the REST API and MCP. Never a secret.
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
