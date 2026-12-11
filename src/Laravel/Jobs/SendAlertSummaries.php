<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Shieldon\Laravel\Notifications\AlertNotifier;

/**
 * Sends the summaries of the alerts the throttle held back, once their
 * window is over, so they go out even when no ban follows.
 *
 * AlertNotifier queues it, delayed to the end of the window, when the
 * first alert of a window is held back. Each summary is claimed once in
 * the shared store, so a late ban that brings the summary first, or a
 * second job, sends nothing twice.
 */
final class SendAlertSummaries implements ShouldQueue
{
    /**
     * @param  int  $delay  Seconds before it runs. A queue with a maximum delay (SQS: 15 minutes) needs a window no longer than that.
     */
    public function __construct(
        public int $delay,
        public ?string $connection = null,
        public ?string $queue = null,
    ) {}

    public function handle(AlertNotifier $notifier): void
    {
        $notifier->flush();
    }
}
