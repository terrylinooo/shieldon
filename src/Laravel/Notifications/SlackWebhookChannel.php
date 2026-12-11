<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\InvalidAlertSetting;

/**
 * Posts a FirewallAlert to a Slack incoming webhook, the "slack" route of
 * shieldon.notifications, through Core's SlackWebhookSender. It needs no
 * Slack package.
 */
final readonly class SlackWebhookChannel
{
    public function __construct(private AlertRoutes $routes) {}

    /**
     * @throws InvalidAlertSetting when the route is not an https URL; the message leaves the URL out.
     * @throws AlertFailed when Slack cannot be reached or refuses the message, so the queue retries it.
     */
    public function send(object $notifiable, FirewallAlert $notification): void
    {
        $route = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('slack', $notification) : null;

        $this->routes->send('slack', $route, $notification->toAlert());
    }
}
