<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;

/**
 * Sends alerts to a Slack incoming webhook, without link previews.
 *
 * The message is made of Block Kit blocks in plain text: the subject as a
 * header, then the intro and the details. Slack reads nothing in them as
 * formatting, so a "*" or "_" in a site's name shows as it is, as on
 * Discord and Telegram. The plain "text" alongside is what notifications
 * show.
 */
final readonly class SlackWebhookSender implements AlertSender
{
    /**
     * Slack cuts or refuses longer messages.
     */
    public const MAX_LENGTH = 40000;

    /**
     * The longest text of a header block.
     */
    public const HEADER_LENGTH = 150;

    /**
     * The longest text of a section block.
     */
    public const SECTION_LENGTH = 3000;

    private Secret $url;

    /**
     * @param  string  $url  The webhook URL, https://hooks.slack.com/services/...; keep it in your configuration, it is a secret.
     *
     * @throws InvalidAlertSetting when $url is not an https URL; the message leaves the URL out.
     */
    public function __construct(
        private WebhookPoster $poster,
        #[SensitiveParameter] string $url,
    ) {
        WebhookUrl::assertHttps('The Slack webhook URL', 'slack_webhook_url', $url);
        $this->url = new Secret($url);
    }

    public function send(Alert $alert): void
    {
        $this->poster->post('Slack', $this->url->reveal(), self::payload($alert));
    }

    /**
     * The webhook's JSON body; "blocks" is left out when the alert has no
     * text for one (an empty custom message).
     *
     * @return array{text: string, blocks?: list<array{type: string, text: array{type: string, text: string, emoji: bool}}>, unfurl_links: bool, unfurl_media: bool}
     */
    public static function payload(Alert $alert): array
    {
        $blocks = [];
        $body = implode("\n", [$alert->intro, ...$alert->detailLines()]);

        // Slack refuses a block with no text.
        if ($alert->subject !== '') {
            $blocks[] = self::block('header', Truncate::to($alert->subject, self::HEADER_LENGTH));
        }

        if (trim($body) !== '') {
            $blocks[] = self::block('section', Truncate::to($body, self::SECTION_LENGTH));
        }

        $payload = [
            // A cut inside an entity ("&am…") would leave half of it.
            'text' => (string) preg_replace('/&[a-z]*…$/u', '…', Truncate::to(self::escape($alert->text()), self::MAX_LENGTH)),
            'blocks' => $blocks,
            'unfurl_links' => false,
            'unfurl_media' => false,
        ];

        // Slack may refuse an empty list of blocks; without one it shows the text.
        if ($blocks === []) {
            unset($payload['blocks']);
        }

        return $payload;
    }

    /**
     * @return array{type: string, text: array{type: string, text: string, emoji: bool}}
     */
    private static function block(string $type, string $text): array
    {
        return ['type' => $type, 'text' => ['type' => 'plain_text', 'text' => $text, 'emoji' => false]];
    }

    /**
     * Slack reads <, > and & as markup in the plain "text".
     */
    private static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
