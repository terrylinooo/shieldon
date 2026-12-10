<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Queries\DailyCount;
use Shieldon\Core\Queries\DashboardStats;
use Shieldon\Core\Rules\Rule;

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

    public static function time(?DateTimeInterface $time): ?string
    {
        return $time === null
            ? null
            : DateTimeImmutable::createFromInterface($time)->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }
}
