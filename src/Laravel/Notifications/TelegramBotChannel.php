<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\InvalidAlertSetting;

/**
 * Posts a FirewallAlert to a Telegram chat through a bot, the "telegram" route of
 * shieldon.notifications, through Core's TelegramBotSender. It needs no
 * Telegram package. The route holds "token" and "chat_id" (and "api_base"
 * for your own Bot API server).
 */
final readonly class TelegramBotChannel
{
    public function __construct(private AlertRoutes $routes) {}

    /**
     * @throws InvalidAlertSetting when the route is incomplete or malformed; the message leaves the token out.
     * @throws AlertFailed when Telegram cannot be reached or refuses the message, so the queue retries it.
     */
    public function send(object $notifiable, FirewallAlert $notification): void
    {
        $route = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('telegram', $notification) : null;

        $this->routes->send('telegram', $route, $notification->toAlert());
    }
}
