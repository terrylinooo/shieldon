<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\AlertKind;

/**
 * Lets one alert of each kind through per window and counts the rest, so
 * a flood of bans costs one message plus one summary, not one per ban.
 *
 * Windows are fixed and aligned to the Unix epoch (10 minutes by default),
 * not to the first alert: two alerts on either side of a boundary, such as
 * 10:09:59 and 10:10:00, are both sent. The first alert of a kind in a
 * window is sent; the others are counted.
 * Once the window is over, its count is reported once, in a Suppressed
 * summary: by the first alert of a later window, or by due(), which you
 * schedule so a summary also goes out when no new alert follows. The
 * counts of every past window still waiting are summed into one summary
 * per kind, so a hit never brings more than one summary with it. Counts
 * are kept for $lookback windows after their own (an hour by default), so
 * a late or skipped run still finds them; a window older than that, with
 * no alert and no due() since, is dropped unreported. The counts are
 * keyed by the window's length too, so changing $window (or $scope)
 * starts afresh: the summaries still waiting under the old length are
 * dropped unreported.
 *
 * The counts live in the CounterStore, so every worker sharing the store
 * shares the throttle; a store kept in the PHP process throttles nothing
 * under PHP-FPM. Each step is one increment: on a store that increments
 * atomically (PdoCounterStore, the Laravel cache store) two workers never
 * both send the first alert of a window or both send one summary. On one
 * that reads, then writes (SimpleCacheCounterStore), they now and then
 * may, and a count may come out short. A ban counted by a slow worker
 * after its window's summary went out is not reported.
 */
final readonly class AlertThrottle
{
    public const DEFAULT_WINDOW = 600;

    public const DEFAULT_LOOKBACK = 6;

    public const DEFAULT_SCOPE = 'default';

    /**
     * The most past windows a summary may wait in: each is one read of the
     * store per kind when a window's first alert comes and on every due().
     */
    public const MAX_LOOKBACK = 1000;

    /**
     * The longest a count may be kept, $window times ($lookback + 1), in
     * seconds: 366 days.
     */
    public const MAX_SPAN = 31_622_400;

    /**
     * @param  int  $window  The length of a window in seconds.
     * @param  int  $lookback  How many past windows a summary waits in, unclaimed.
     * @param  string  $scope  Which counts this throttle shares: letters, digits, "_", "-" and ".".
     *
     * @throws InvalidAlertSetting when $window is less than one second, $lookback less than one window or more than MAX_LOOKBACK, the two together keep counts longer than MAX_SPAN, or $scope is malformed. Strict on purpose: pass constants, or validate values that come from a user's settings first.
     */
    public function __construct(
        private CounterStore $counters,
        private Clock $clock,
        public int $window = self::DEFAULT_WINDOW,
        public int $lookback = self::DEFAULT_LOOKBACK,
        public string $scope = self::DEFAULT_SCOPE,
    ) {
        if ($window < 1) {
            throw new InvalidAlertSetting(sprintf('The alert window must last at least one second, %d given.', $window), 'window');
        }

        if ($lookback < 1 || $lookback > self::MAX_LOOKBACK) {
            throw new InvalidAlertSetting(sprintf('The alert lookback must be from one to %d windows, %d given.', self::MAX_LOOKBACK, $lookback), 'lookback');
        }

        // Divided rather than multiplied, which could overflow.
        if (intdiv(self::MAX_SPAN, $lookback + 1) < $window) {
            throw new InvalidAlertSetting(sprintf('The alert window (%d seconds) times the lookback plus one (%d) must not exceed 366 days.', $window, $lookback + 1), 'window');
        }

        if (preg_match('/^[A-Za-z0-9_.-]+$/D', $scope) !== 1) {
            throw new InvalidAlertSetting('The alert scope must be made of letters, digits, "_", "-" and ".".', 'scope');
        }
    }

    /**
     * Count one alert of $kind. It is sent when it is the first of its kind
     * in the current window; the summary of the earlier windows that are
     * still due comes with it.
     */
    public function hit(AlertKind $kind): ThrottleDecision
    {
        $index = $this->index();
        $first = $this->counters->increment($this->key($kind, $index), $this->ttl()) === 1;

        return new ThrottleDecision($first, $first ? $this->claimAll($kind, $index) : null);
    }

    /**
     * The summaries of past windows that no one has sent yet, one per kind
     * that had alerts held back, in the order of $kinds. Each window is
     * counted once, across every worker; run it at least once per window to
     * send them on time.
     *
     * @param  list<AlertKind>  $kinds
     * @return list<Suppressed>
     */
    public function due(array $kinds): array
    {
        $index = $this->index();
        $due = [];

        foreach ($kinds as $kind) {
            $summary = $this->claimAll($kind, $index);

            if ($summary !== null) {
                $due[] = $summary;
            }
        }

        return $due;
    }

    /**
     * The past windows of $kind that held alerts back and that no one has
     * claimed yet, summed into one summary.
     */
    private function claimAll(AlertKind $kind, int $current): ?Suppressed
    {
        $held = 0;
        $first = null;
        $last = 0;

        for ($index = $current - $this->lookback; $index < $current; $index++) {
            $count = $this->claim($kind, $index);

            if ($count > 0) {
                $held += $count;
                $first ??= $index;
                $last = $index;
            }
        }

        if ($first === null) {
            return null;
        }

        $now = $this->clock->now();

        return new Suppressed($kind, $held, $now->setTimestamp($first * $this->window), $now->setTimestamp(($last + 1) * $this->window));
    }

    /**
     * How many alerts window $index held back, if no one has claimed them
     * yet; zero otherwise.
     */
    private function claim(AlertKind $kind, int $index): int
    {
        $held = $this->counters->get($this->key($kind, $index)) - 1;

        if ($held < 1 || $this->counters->increment($this->key($kind, $index).':summary', $this->ttl()) !== 1) {
            return 0;
        }

        return $held;
    }

    private function index(): int
    {
        return intdiv($this->clock->now()->getTimestamp(), $this->window);
    }

    private function key(AlertKind $kind, int $index): string
    {
        return sprintf('shieldon:alert:%s:%s:%d:%d', $this->scope, $kind->value, $this->window, $index);
    }

    /**
     * A window's counts are read during the $lookback windows after it, so
     * they outlive the window they count.
     */
    private function ttl(): int
    {
        return ($this->lookback + 1) * $this->window;
    }
}
