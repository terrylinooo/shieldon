<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Shieldon\Laravel\Events\ApprovalRequested;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Throwable;

/**
 * Sends a FirewallAlert to the routes in shieldon.notifications when an
 * API key's write waits for approval (AlertNotifier::approval()), if
 * approval_requested is one of its events.
 *
 * As SendFirewallAlert does for bans, it only queues the notification,
 * and a failure (a wrong notification class, a queue that is down) is
 * reported to the exception handler instead of thrown: the request is
 * stored and on the Approvals page either way, and the agent is told so.
 */
final readonly class SendApprovalAlert
{
    public function __construct(
        private AlertNotifier $notifier,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(ApprovalRequested $event): void
    {
        try {
            $this->notifier->approval($event->approval);
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }
}
