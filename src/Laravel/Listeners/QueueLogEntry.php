<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Config\Repository as Config;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Laravel\Jobs\StoreLogEntry;
use Shieldon\Laravel\Support\Options;

/**
 * Queues a log entry for every blocked visitor (shieldon.logs).
 *
 * The listener itself runs during the request and only pushes a job; the
 * database write happens on the queue. A queued listener could not take
 * its connection and queue from the config, so it hands them to the job.
 */
final readonly class QueueLogEntry
{
    public function __construct(
        private Config $config,
        private Bus $bus,
    ) {}

    public function handle(VisitorBlocked $event): void
    {
        $options = Options::from($this->config, 'logs');

        if (! $options->bool('enabled', true)) {
            return;
        }

        [$connection, $queue] = QueueOptions::from($options);

        $this->bus->dispatch(new StoreLogEntry(
            LogEntry::fromVerdict($event->visitor, $event->verdict, $event->occurredAt),
            $connection,
            $queue,
        ));
    }
}
