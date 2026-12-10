<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Shieldon\Core\Events\VisitorBlocked;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Laravel\Jobs\StoreLogEntry;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Queues a log entry for every blocked visitor (shieldon.logs).
 *
 * The listener itself runs during the request and only pushes a job; the
 * database write happens on the queue. A queued listener could not take
 * its connection and queue from the config, so it hands them to the job.
 * A failure to queue (the queue is down) is reported to the exception
 * handler, not thrown: the visitor still gets the block page.
 */
final readonly class QueueLogEntry
{
    public function __construct(
        private Config $config,
        private Bus $bus,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(VisitorBlocked $event): void
    {
        try {
            $this->queue($event);
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }

    private function queue(VisitorBlocked $event): void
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
