<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;

/**
 * Posts a FirewallAlert to a Slack incoming webhook, the "slack" route of
 * shieldon.notifications. It needs no Slack package.
 */
final readonly class SlackWebhookChannel
{
    private const TIMEOUT = 5;

    public function __construct(private Http $http) {}

    /**
     * @throws InvalidArgumentException when the route is not an https URL.
     * @throws RequestException when Slack refuses the message, so the queue retries it.
     */
    public function send(object $notifiable, FirewallAlert $notification): void
    {
        $url = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('slack', $notification) : null;

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new InvalidArgumentException('The slack route of shieldon.notifications must be an https webhook URL.');
        }

        $this->http->timeout(self::TIMEOUT)->post($url, $notification->toSlackWebhook($notifiable))->throw();
    }
}
