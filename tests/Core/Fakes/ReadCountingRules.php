<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use DateTimeImmutable;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;

/**
 * A rule store that counts the rules read out of it: $read through
 * edgeBans(), $listed through list().
 */
final class ReadCountingRules implements RuleRepository
{
    public int $read = 0;

    public int $listed = 0;

    public function __construct(private readonly RuleRepository $inner) {}

    public function find(string $ip): ?Rule
    {
        return $this->inner->find($ip);
    }

    public function save(Rule $rule): void
    {
        $this->inner->save($rule);
    }

    public function delete(string $ip, RuleType ...$types): bool
    {
        return $this->inner->delete($ip, ...$types);
    }

    public function recordAttempt(string $ip, int $within, int $resetAfter): int
    {
        return $this->inner->recordAttempt($ip, $within, $resetAfter);
    }

    public function escalate(string $ip): bool
    {
        return $this->inner->escalate($ip);
    }

    public function lift(string $ip): bool
    {
        return $this->inner->lift($ip);
    }

    public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array
    {
        $rules = $this->inner->list($type, $limit, $offset);
        $this->listed += count($rules);

        return $rules;
    }

    public function count(?RuleType $type = null): int
    {
        return $this->inner->count($type);
    }

    public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array
    {
        $rules = $this->inner->edgeBans($manual, $limit, $after);
        $this->read += count($rules);

        return $rules;
    }

    public function countEdgeBans(): int
    {
        return $this->inner->countEdgeBans();
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        return $this->inner->prune($cutoff);
    }
}
