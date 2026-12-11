<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Throwable;

/**
 * Sends a FirewallAlert to the routes in shieldon.notifications when one
 * of its events happens: a ban escalated, a temporary ban, a manual ban.
 *
 * The listener runs where the event happens and only counts the alert in
 * the throttle and queues the notification (AlertNotifier); mail and
 * webhooks are sent by a queue worker, so the banned request never waits
 * for them.
 *
 * The listener is synchronous so it can pick the notification's connection
 * and queue from the configuration, and so the throttle counts the ban
 * when it happens. It runs inside the firewall, so a failure here (a wrong
 * notification class, a throttle store or a queue that is down) is
 * reported to the exception handler instead of thrown: the visitor still
 * gets the block page, the ban is still stored. The events to notify
 * about are read when a ban happens, not when the listener is built, so a
 * long-running worker sees a change.
 */
final readonly class SendFirewallAlert
{
    public function __construct(
        private AlertNotifier $notifier,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(IpBanned|BanEscalated $event): void
    {
        try {
            $this->notifier->ban($event);
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }
}
