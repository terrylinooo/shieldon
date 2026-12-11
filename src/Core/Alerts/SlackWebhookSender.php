<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;

/**
 * Sends alerts to a Slack incoming webhook, without link previews.
 *
 * The subject is shown in bold between "*"; Slack has no way to escape a
 * "*", so keep it out of the subjects of custom messages.
 */
final readonly class SlackWebhookSender implements AlertSender
{
    /**
     * Slack cuts or refuses longer messages.
     */
    public const MAX_LENGTH = 40000;

    /**
     * @param  string  $url  The webhook URL, https://hooks.slack.com/services/...; keep it in your configuration, it is a secret.
     *
     * @throws InvalidArgumentException when $url is not an https URL; the message leaves the URL out.
     */
    public function __construct(
        private WebhookPoster $poster,
        #[SensitiveParameter] private string $url,
    ) {
        WebhookUrl::assertHttps('The Slack webhook URL', $url);
    }

    public function send(Alert $alert): void
    {
        $this->poster->post('Slack', $this->url, self::payload($alert));
    }

    /**
     * The webhook's JSON body.
     *
     * @return array{text: string, unfurl_links: bool, unfurl_media: bool}
     */
    public static function payload(Alert $alert): array
    {
        $lines = ['*'.self::escape($alert->subject).'*', self::escape($alert->intro)];

        foreach ($alert->detailLines() as $line) {
            $lines[] = self::escape($line);
        }

        return [
            'text' => Truncate::to(implode("\n", $lines), self::MAX_LENGTH),
            'unfurl_links' => false,
            'unfurl_media' => false,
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
     * Slack reads <, > and & as markup.
     */
    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
