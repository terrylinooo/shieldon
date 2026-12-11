<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\InvalidAlertSetting;

/**
 * Posts a FirewallAlert to a Discord webhook, the "discord" route of
 * shieldon.notifications, through Core's DiscordWebhookSender. It needs no
 * Discord package.
 */
final readonly class DiscordWebhookChannel
{
    public function __construct(private AlertRoutes $routes) {}

    /**
     * @throws InvalidAlertSetting when the route is not an https URL; the message leaves the URL out.
     * @throws AlertFailed when Discord cannot be reached or refuses the message, so the queue retries it.
     */
    public function send(object $notifiable, FirewallAlert $notification): void
    {
        $route = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('discord', $notification) : null;

        $this->routes->send('discord', $route, $notification->toAlert());
    }
}
