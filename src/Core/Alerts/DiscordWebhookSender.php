<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;

/**
 * Sends alerts to a Discord webhook. The message pings no one, whatever
 * its text says.
 */
final readonly class DiscordWebhookSender implements AlertSender
{
    /**
     * Discord refuses longer messages.
     */
    public const MAX_LENGTH = 2000;

    /**
     * @param  string  $url  The webhook URL, https://discord.com/api/webhooks/...; keep it in your configuration, it is a secret.
     *
     * @throws InvalidArgumentException when $url is not an https URL.
     */
    public function __construct(
        private WebhookClient $http,
        #[SensitiveParameter] private string $url,
    ) {
        WebhookClient::assertHttps('The Discord webhook URL', $url);
    }

    public function send(Alert $alert): void
    {
        $this->http->post('Discord', $this->url, self::payload($alert));
    }

    /**
     * The webhook's JSON body.
     *
     * @return array{content: string, allowed_mentions: array{parse: list<string>}}
     */
    public static function payload(Alert $alert): array
    {
        $lines = ['**'.self::escape($alert->subject).'**', self::escape($alert->intro)];

        foreach ($alert->detailLines() as $line) {
            $lines[] = self::escape($line);
        }

        return [
            'content' => Truncate::to(implode("\n", $lines), self::MAX_LENGTH),
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * Discord reads these characters as Markdown.
     */
    private static function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\*_~`|>\[\]])/', '\\\\$1', $text);
    }
}
