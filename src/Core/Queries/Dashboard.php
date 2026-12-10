<?php

declare(strict_types=1);

namespace Shieldon\Core\Queries;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Rules\RuleType;

/**
 * The figures on the admin panel's dashboard: the active rules by type,
 * what the firewall did in the last day and the last $days days, and how
 * many requests it stopped in each of those days.
 *
 * Days are the 24-hour spans ending with the current second, not calendar
 * days, so no time zone is involved: the panel labels them in the reader's
 * own. Every
 * figure is one count on the stores, 3 + 2 x actions + $days in all (about
 * twenty for a week, a hundred and more for MAX_DAYS), so this belongs in
 * the panel, never on the request path.
 */
final readonly class Dashboard
{
    public const MAX_DAYS = 90;

    private const DAY = 86_400;

    /**
     * @throws InvalidArgumentException when $days is not between 1 and MAX_DAYS.
     */
    public function __construct(
        private RuleRepository $rules,
        private LogRepository $logs,
        private Clock $clock,
        private int $days = 7,
    ) {
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException(sprintf('The dashboard covers between 1 and %d days, %d given.', self::MAX_DAYS, $days));
        }
    }

    public function __invoke(): DashboardStats
    {
        $now = $this->clock->now();
        // "until" is exclusive: end a second after now so the entries of
        // this very second are counted too.
        $end = $now->getTimestamp() + 1;
        $start = $end - $this->days * self::DAY;

        $rules = [];

        foreach (RuleType::cases() as $type) {
            $rules[$type->value] = $this->rules->count($type);
        }

        $daily = [];

        for ($since = $start; $since < $end; $since += self::DAY) {
            $daily[] = new DailyCount($this->at($since), $this->count($since, $since + self::DAY));
        }

        return new DashboardStats(
            $now,
            $this->days,
            $rules,
            $this->byAction($end - self::DAY, $end),
            $this->byAction($start, $end),
            $daily,
        );
    }

    /**
     * @return array<value-of<Action>, int>
     */
    private function byAction(int $since, int $until): array
    {
        $counts = [];

        foreach (Action::cases() as $action) {
            $counts[$action->value] = $this->count($since, $until, $action);
        }

        return $counts;
    }

    private function count(int $since, int $until, ?Action $action = null): int
    {
        return $this->logs->count(new LogQuery(action: $action, since: $this->at($since), until: $this->at($until)));
    }

    private function at(int $timestamp): DateTimeImmutable
    {
        return $this->clock->now()->setTimestamp($timestamp);
    }
}
