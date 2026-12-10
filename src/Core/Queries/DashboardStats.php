<?php

declare(strict_types=1);

namespace Shieldon\Core\Queries;

use DateTimeImmutable;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Rules\RuleType;

/**
 * The dashboard's figures at one moment; see Dashboard.
 */
final readonly class DashboardStats
{
    /**
     * @param  int  $days  How many days $period and $daily cover.
     * @param  array<value-of<RuleType>, int>  $rules  Active rules by type.
     * @param  array<value-of<Action>, int>  $lastDay  Logged entries of the last 24 hours by action.
     * @param  array<value-of<Action>, int>  $period  Logged entries of the last $days days by action.
     * @param  list<DailyCount>  $daily  Logged entries per 24 hours, oldest first.
     */
    public function __construct(
        public DateTimeImmutable $generatedAt,
        public int $days,
        public array $rules,
        public array $lastDay,
        public array $period,
        public array $daily,
    ) {}
}
