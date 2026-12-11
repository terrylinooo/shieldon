<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Holds the ban events of a request and sends their alerts when send() is
 * called, so the visitor does not wait for the channels.
 *
 * Register its listeners instead of SendBanAlerts', and call send() once
 * the response is out, from a shutdown function:
 *
 *     $deferred = new DeferredAlerts($alerts);
 *     $events = new EventDispatcher($deferred->listeners());
 *     register_shutdown_function(function () use ($deferred): void {
 *         if (function_exists('fastcgi_finish_request')) {
 *             fastcgi_finish_request();
 *         }
 *         $deferred->send();
 *     });
 *
 * Ending the response is left to you, since how depends on the server
 * (fastcgi_finish_request() under PHP-FPM). The worker stays busy until
 * the alerts are sent, so the HTTP client's timeout still matters. The
 * events are kept in this object only, for this request: send() before
 * the process ends, or they are lost. Like SendBanAlerts, it never throws.
 */
final class DeferredAlerts
{
    /** @var list<object> */
    private array $pending = [];

    public function __construct(private readonly SendBanAlerts $alerts) {}

    /**
     * Keep $event for send().
     */
    public function __invoke(object $event): void
    {
        $this->pending[] = $event;
    }

    /**
     * Send the alerts of the events kept so far, in the order they came,
     * and forget them, so a second call sends nothing twice.
     */
    public function send(): void
    {
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $event) {
            ($this->alerts)($event);
        }
    }

    /**
     * This holder for the events SendBanAlerts handles, for EventDispatcher.
     *
     * @return array<class-string, list<callable(object): void>>
     */
    public function listeners(): array
    {
        return [IpBanned::class => [$this], BanEscalated::class => [$this]];
    }
}
