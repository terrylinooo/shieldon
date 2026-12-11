<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;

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
     * @throws InvalidArgumentException when $url is not an https URL; the message leaves the URL out.
     */
    public function __construct(
        private WebhookPoster $poster,
        #[SensitiveParameter] private string $url,
    ) {
        WebhookUrl::assertHttps('The Discord webhook URL', $url);
    }

    public function send(Alert $alert): void
    {
        $this->poster->post('Discord', $this->url, self::payload($alert));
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

        // A cut right after an escaping backslash would leave it escaping the "…".
        $content = (string) preg_replace('/(?<!\\\\)((?:\\\\\\\\)*)\\\\…$/u', '$1…', Truncate::to(implode("\n", $lines), self::MAX_LENGTH));

        return [
            'content' => $content,
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /**
     * What var_dump() and print_r() show, without the secret URL.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['poster' => $this->poster, 'url' => '[redacted]'];
    }

    /**
     * Discord reads these characters as Markdown.
     */
    private static function escape(string $text): string
    {
        return (string) preg_replace('/([\\\\*_~`|>\[\]])/', '\\\\$1', $text);
    }
}
