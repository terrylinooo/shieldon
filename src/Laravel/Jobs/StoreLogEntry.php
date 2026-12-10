<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Logs\LogEntry;

/**
 * Writes one log entry off the request path.
 */
final class StoreLogEntry implements ShouldQueue
{
    public function __construct(
        public readonly LogEntry $entry,
        public ?string $connection = null,
        public ?string $queue = null,
    ) {}

    public function handle(LogRepository $logs): void
    {
        $logs->append($this->entry);
    }
}
