<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\AlertKind;

/**
 * Lets one alert of each kind through per window and counts the rest, so
 * a flood of bans costs one message plus one summary, not one per ban.
 *
 * Windows are fixed and aligned to the Unix epoch (10 minutes by default).
 * The first alert of a kind in a window is sent; the others are counted.
 * Once the window is over, its count is reported once, as a Suppressed
 * summary: by the first alert of the next window, or by due(), which you
 * may schedule so a summary also goes out when no new alert follows.
 *
 * The counts live in the CounterStore, so every worker sharing the store
 * shares the throttle; a store kept in the PHP process throttles nothing
 * under PHP-FPM. Each step is one atomic increment, so two workers never
 * both send the first alert of a window or both send one summary. A ban
 * counted by a slow worker after its window's summary went out is not
 * reported.
 */
final readonly class AlertThrottle
{
    public const DEFAULT_WINDOW = 600;

    /**
     * @param  int  $window  The length of a window in seconds.
     *
     * @throws InvalidArgumentException when $window is less than one second.
     */
    public function __construct(
        private CounterStore $counters,
        private Clock $clock,
        public int $window = self::DEFAULT_WINDOW,
    ) {
        if ($window < 1) {
            throw new InvalidArgumentException(sprintf('The alert window must last at least one second, %d given.', $window));
        }
    }

    /**
     * Count one alert of $kind. It is sent when it is the first of its kind
     * in the current window; the previous window's summary comes with it.
     */
    public function hit(AlertKind $kind): ThrottleDecision
    {
        $index = $this->index();
        $first = $this->counters->increment($this->key($kind, $index), $this->ttl()) === 1;

        return new ThrottleDecision($first, $first ? $this->claim($kind, $index - 1) : null);
    }

    /**
     * The summaries of the previous window that no one has sent yet, one
     * per kind that had alerts held back. Each is returned once, across
     * every worker; run it at least once per window to send them all.
     *
     * @param  list<AlertKind>  $kinds
     * @return list<Suppressed>
     */
    public function due(array $kinds): array
    {
        $index = $this->index() - 1;
        $due = [];

        foreach ($kinds as $kind) {
            $summary = $this->claim($kind, $index);

            if ($summary !== null) {
                $due[] = $summary;
            }
        }

        return $due;
    }

    /**
     * The summary of window $index, if it held alerts back and no one has
     * claimed it yet.
     */
    private function claim(AlertKind $kind, int $index): ?Suppressed
    {
        $held = $this->counters->get($this->key($kind, $index)) - 1;

        if ($held < 1 || $this->counters->increment($this->key($kind, $index).':summary', $this->ttl()) !== 1) {
            return null;
        }

        $from = $this->clock->now()->setTimestamp($index * $this->window);

        return new Suppressed($kind, $held, $from, $from->setTimestamp(($index + 1) * $this->window));
    }

    private function index(): int
    {
        return intdiv($this->clock->now()->getTimestamp(), $this->window);
    }

    private function key(AlertKind $kind, int $index): string
    {
        return sprintf('shieldon:alert:%s:%d:%d', $kind->value, $this->window, $index);
    }

    /**
     * A window's counts are read during the next window, so they outlive
     * the window they count.
     */
    private function ttl(): int
    {
        return 2 * $this->window;
    }
}
