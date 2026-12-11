<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use Closure;
use Shieldon\Laravel\Enums\HealthStatus;
use Throwable;

/**
 * The lines of one run of the doctor, in the order they were checked.
 */
final class HealthReport
{
    /** @var list<HealthCheck> */
    private array $checks = [];

    public function add(string $label, HealthStatus $status, string $detail): void
    {
        $this->checks[] = new HealthCheck($label, $status, $detail);
    }

    /**
     * Run a check and add its line. A check that needs something already
     * failed is skipped with $skip as the reason.
     *
     * @param  Closure(): string  $check  Returns a short detail; throws on failure.
     */
    public function check(string $label, Closure $check, ?string $skip = null): bool
    {
        if ($skip !== null) {
            $this->add($label, HealthStatus::Skip, $skip);

            return false;
        }

        try {
            $this->add($label, HealthStatus::Ok, $check());

            return true;
        } catch (Throwable $e) {
            $this->add($label, HealthStatus::Fail, $e->getMessage());

            return false;
        }
    }

    /**
     * @return list<HealthCheck>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    public function failed(): bool
    {
        foreach ($this->checks as $check) {
            if ($check->status === HealthStatus::Fail) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many lines have each status, every status listed.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_map(static fn (HealthStatus $status): string => $status->value, HealthStatus::cases()), 0);

        foreach ($this->checks as $check) {
            $counts[$check->status->value]++;
        }

        return $counts;
    }
}
