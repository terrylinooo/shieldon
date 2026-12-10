<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;

/**
 * A fixed time window aligned to the Unix epoch, counted in a CounterStore.
 *
 * The window number is part of the key, so each window starts from zero
 * whether or not the store has expired the previous counter yet.
 *
 * @internal
 */
final readonly class Window
{
    public function __construct(
        private CounterStore $counters,
        private Clock $clock,
        public int $seconds,
    ) {
        if ($seconds < 1) {
            throw new InvalidArgumentException(sprintf('A window must last at least one second, %d given.', $seconds));
        }
    }

    /**
     * Count one hit for $subject and return the hits so far in this window
     * and the seconds until the window closes.
     *
     * @return array{int, int}
     */
    public function hit(string $name, string $subject): array
    {
        $now = $this->clock->now()->getTimestamp();
        $index = intdiv($now, $this->seconds);
        $hits = $this->counters->increment($this->key($name, $subject, $index), $this->seconds);

        return [$hits, ($index + 1) * $this->seconds - $now];
    }

    /**
     * Start the count of $subject in the current window over.
     */
    public function forget(string $name, string $subject): void
    {
        $this->counters->forget($this->key($name, $subject, intdiv($this->clock->now()->getTimestamp(), $this->seconds)));
    }

    private function key(string $name, string $subject, int $index): string
    {
        return sprintf('shieldon:%s:%d:%d:%s', $name, $this->seconds, $index, $subject);
    }
}
