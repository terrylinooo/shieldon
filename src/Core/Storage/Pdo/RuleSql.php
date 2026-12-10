<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use Shieldon\Core\Rules\RuleType;

/**
 * The SQL of the rule repositories' atomic writes, shared by
 * PdoRuleRepository and the Laravel EloquentRuleRepository so the two
 * cannot drift apart. Every value is a bound parameter; the table name
 * comes already quoted (and prefixed) from the caller.
 *
 * Internal to the Shieldon packages: not covered by semantic versioning
 * for third-party code, and released in step with Shieldon\Laravel, which
 * uses it. An architecture test keeps every other caller out.
 *
 * @internal
 */
final class RuleSql
{
    /**
     * The condition for a rule that has not expired; binds the current time.
     */
    public const ACTIVE = '(expires_at IS NULL OR expires_at > ?)';

    /**
     * RuleRepository::recordAttempt() in one statement, which decides from
     * the stored values so concurrent attempts each count. MySQL evaluates
     * SET left to right, so attempts must come before last_attempt_at
     * changes. Bind recordAttemptParams().
     */
    public static function recordAttempt(string $table): string
    {
        return sprintf(
            'UPDATE %s SET
                attempts = CASE
                    WHEN ? - COALESCE(last_attempt_at, created_at) <= ? THEN attempts + 1
                    WHEN ? - COALESCE(last_attempt_at, created_at) > ? THEN 0
                    ELSE attempts
                END,
                last_attempt_at = ?
            WHERE ip = ? AND %s',
            $table, self::ACTIVE,
        );
    }

    /**
     * @return list<int|string>
     */
    public static function recordAttemptParams(string $ip, int $now, int $within, int $resetAfter): array
    {
        return [$now, $within, $now, $resetAfter, $now, $ip, $now];
    }

    /**
     * RuleRepository::escalate(): the active temporary ban of an address
     * becomes Rule::escalated(), and nothing else changes, in one
     * conditional statement. Bind escalateParams().
     */
    public static function escalate(string $table): string
    {
        return sprintf(
            'UPDATE %s SET type = ?, expires_at = NULL, created_at = ?, attempts = 0, last_attempt_at = ?
            WHERE ip = ? AND type = ? AND %s',
            $table, self::ACTIVE,
        );
    }

    /**
     * @return list<int|string>
     */
    public static function escalateParams(string $ip, int $now): array
    {
        return [RuleType::Deny->value, $now, $now, $ip, RuleType::TemporaryDeny->value, $now];
    }
}
