<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Queries\DailyCount;
use Shieldon\Core\Queries\DashboardStats;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Audit\AuditEntry;
use Shieldon\Laravel\Auth\Account;

/**
 * How the panel API writes Core's value objects. Times are ISO 8601 in
 * UTC; the panel shows them in the reader's time zone.
 */
final class Json
{
    /**
     * @return array<string, mixed>
     */
    public static function rule(Rule $rule, DateTimeImmutable $now): array
    {
        return [
            'ip' => $rule->ip,
            'type' => $rule->type->value,
            'reason' => $rule->reason->value,
            'created_at' => self::time($rule->createdAt),
            'expires_at' => self::time($rule->expiresAt),
            'seconds_left' => $rule->secondsLeft($now),
            'attempts' => $rule->attempts,
            'last_attempt_at' => self::time($rule->lastAttemptAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function edgeSync(EdgeSyncRecord $record): array
    {
        return [
            'name' => $record->name,
            'provider' => $record->provider,
            'synced_at' => self::time($record->syncedAt),
            'succeeded' => $record->succeeded(),
            'added' => $record->added,
            'removed' => $record->removed,
            'unchanged' => $record->unchanged,
            'duplicates' => $record->duplicates,
            'excluded' => (object) $record->excluded,
            'over_cap' => $record->overCap,
            'held' => $record->held,
            'error' => $record->error,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function log(LogEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'ip' => $entry->ip,
            'action' => $entry->action->value,
            'reason' => $entry->reason?->value,
            'detail' => $entry->detail,
            'method' => $entry->method,
            'path' => $entry->path,
            'user_agent' => $entry->userAgent,
            'occurred_at' => self::time($entry->occurredAt),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function dashboard(DashboardStats $stats): array
    {
        return [
            'generated_at' => self::time($stats->generatedAt),
            'days' => $stats->days,
            'rules' => $stats->rules,
            'last_day' => $stats->lastDay,
            'period' => $stats->period,
            'daily' => array_map(static fn (DailyCount $day): array => [
                'since' => self::time($day->since),
                'count' => $day->count,
            ], $stats->daily),
        ];
    }

    /**
     * An account, without anything secret.
     *
     * @return array<string, mixed>
     */
    public static function account(Account $account): array
    {
        return [
            'id' => $account->id,
            'username' => $account->username,
            'name' => $account->name,
            'role' => $account->role->value,
            'permissions' => $account->permissions->toArray(),
            'custom' => $account->isCustom(),
            'two_factor' => $account->twoFactor,
            'last_login_at' => self::timestamp($account->lastLoginAt),
            'last_login_ip' => $account->lastLoginIp,
            'created_at' => self::timestamp($account->createdAt),
        ];
    }

    /**
     * An audit log entry; it holds no secret (AuditTrail).
     *
     * @return array<string, mixed>
     */
    public static function audit(AuditEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'actor' => [
                'type' => $entry->actor->type->value,
                'id' => $entry->actor->id,
                'name' => $entry->actor->name,
            ],
            'event' => $entry->event,
            'resource' => $entry->resource,
            'target' => $entry->target,
            'before' => $entry->before,
            'after' => $entry->after,
            'ip' => $entry->ip,
            'user_agent' => $entry->userAgent,
            'created_at' => self::timestamp($entry->createdAt),
        ];
    }

    /**
     * @return array{total: int, page: int, per_page: int, last_page: int}
     */
    public static function paging(int $total, int $page, int $perPage): array
    {
        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * 429 for too many sign-in, code or password attempts.
     */
    public static function tooMany(int $seconds): JsonResponse
    {
        return new JsonResponse([
            'message' => sprintf('Too many attempts. Try again in %d seconds.', $seconds),
            'reason' => 'throttled',
            'retry_after' => $seconds,
        ], 429, ['Retry-After' => (string) $seconds]);
    }

    public static function timestamp(?int $time): ?string
    {
        return $time === null ? null : self::time((new DateTimeImmutable)->setTimestamp($time));
    }

    public static function time(?DateTimeInterface $time): ?string
    {
        return $time === null
            ? null
            : DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }
}
