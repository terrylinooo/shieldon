<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\ExpiredPruned;

/**
 * The scheduled clean-up: delete rules that have expired and log entries
 * older than the retention. Never on the request path.
 */
final readonly class PruneExpired
{
    public function __construct(
        private RuleRepository $rules,
        private LogRepository $logs,
        private Clock $clock,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @param  int|null  $logDays  Days of logs to keep; null keeps them all.
     *
     * @throws InvalidArgumentException when $logDays is below one.
     */
    public function __invoke(?int $logDays): ExpiredPruned
    {
        if ($logDays !== null && $logDays < 1) {
            throw new InvalidArgumentException(sprintf('Logs must be kept at least one day, %d given.', $logDays));
        }

        $now = $this->clock->now();
        $pruned = new ExpiredPruned(
            $this->rules->prune($now),
            $logDays === null ? 0 : $this->logs->prune($now->setTimestamp($now->getTimestamp() - $logDays * 86400)),
        );

        $this->events?->dispatch($pruned);

        return $pruned;
    }
}
