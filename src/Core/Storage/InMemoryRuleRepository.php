<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use DateTimeImmutable;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;

/**
 * A RuleRepository that lives in the current PHP process. Meant for tests;
 * rules are lost when the process ends.
 */
final class InMemoryRuleRepository implements RuleRepository
{
    /**
     * @var array<string, Rule>
     */
    private array $rules = [];

    public function __construct(private readonly Clock $clock = new SystemClock) {}

    public function find(string $ip): ?Rule
    {
        $rule = $this->rules[$ip] ?? null;

        return $rule !== null && $rule->isActiveAt($this->clock->now()) ? $rule : null;
    }

    public function save(Rule $rule): void
    {
        $this->rules[$rule->ip] = $rule;
    }

    public function delete(string $ip, RuleType ...$types): bool
    {
        $rule = $this->rules[$ip] ?? null;

        if ($rule === null || ($types !== [] && ! in_array($rule->type, $types, true))) {
            return false;
        }

        unset($this->rules[$ip]);

        return true;
    }

    public function recordAttempt(string $ip, int $within, int $resetAfter): int
    {
        $rule = $this->find($ip);

        if ($rule === null) {
            return 0;
        }

        $rule = $rule->afterAttempt($this->clock->now(), $within, $resetAfter);
        $this->rules[$ip] = $rule;

        return $rule->attempts;
    }

    public function escalate(string $ip): bool
    {
        $rule = $this->find($ip);

        if ($rule?->type !== RuleType::TemporaryDeny) {
            return false;
        }

        $this->rules[$ip] = $rule->escalated($this->clock->now());

        return true;
    }

    public function lift(string $ip): bool
    {
        if ($this->find($ip)?->type !== RuleType::TemporaryDeny) {
            return false;
        }

        unset($this->rules[$ip]);

        return true;
    }

    public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array
    {
        Paging::assert($limit, $offset);

        $rules = $this->active($type);

        usort($rules, static fn (Rule $a, Rule $b): int => [$b->createdAt, $a->ip] <=> [$a->createdAt, $b->ip]);

        return array_slice($rules, $offset, $limit);
    }

    public function count(?RuleType $type = null): int
    {
        return count($this->active($type));
    }

    public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array
    {
        Paging::assert($limit, 0);

        $rules = array_filter(
            $this->active(RuleType::Deny),
            static fn (Rule $rule): bool => ($rule->reason === Reason::ManualBan) === $manual
                && ($manual || $rule->expiresAt === null)
                && ($after === null || [$after->createdAt->getTimestamp(), $rule->ip] > [$rule->createdAt->getTimestamp(), $after->ip]),
        );

        usort($rules, static fn (Rule $a, Rule $b): int => [$b->createdAt, $a->ip] <=> [$a->createdAt, $b->ip]);

        return array_slice($rules, 0, $limit);
    }

    public function countEdgeBans(): int
    {
        return count(array_filter(
            $this->active(RuleType::Deny),
            static fn (Rule $rule): bool => $rule->reason === Reason::ManualBan || $rule->expiresAt === null,
        ));
    }

    public function prune(DateTimeImmutable $cutoff): int
    {
        $before = count($this->rules);
        $this->rules = array_filter($this->rules, static fn (Rule $rule): bool => $rule->isActiveAt($cutoff));

        return $before - count($this->rules);
    }

    /**
     * @return list<Rule>
     */
    private function active(?RuleType $type): array
    {
        $now = $this->clock->now();

        return array_values(array_filter(
            $this->rules,
            static fn (Rule $rule): bool => $rule->isActiveAt($now) && ($type === null || $rule->type === $type),
        ));
    }
}
