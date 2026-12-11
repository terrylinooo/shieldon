<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use LogicException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;

/**
 * Sends alerts to a Discord webhook. The message pings no one and shows
 * no link previews, whatever its text says.
 */
final readonly class DiscordWebhookSender implements AlertSender
{
    /**
     * Discord refuses longer messages.
     */
    public const MAX_LENGTH = 2000;

    /**
     * The message flag SUPPRESS_EMBEDS: no previews of the links in it.
     */
    public const SUPPRESS_EMBEDS = 4;

    /**
     * @param  string  $url  The webhook URL, https://discord.com/api/webhooks/...; keep it in your configuration, it is a secret.
     *
     * @throws InvalidAlertSetting when $url is not an https URL; the message leaves the URL out.
     */
    public function __construct(
        private WebhookPoster $poster,
        #[SensitiveParameter] private string $url,
    ) {
        WebhookUrl::assertHttps('The Discord webhook URL', 'discord_webhook_url', $url);
    }

    public function send(Alert $alert): void
    {
        $this->poster->post('Discord', $this->url, self::payload($alert));
    }

    /**
     * The webhook's JSON body.
     *
     * @return array{content: string, allowed_mentions: array{parse: list<string>}, flags: int}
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
            'flags' => self::SUPPRESS_EMBEDS,
        ];
    }

    /**
     * Refused, since the serialized sender would hold its webhook URL in
     * clear, for a cache or a debugging tool to keep. Build it again from
     * the configuration instead. var_export() and an (array) cast cannot be
     * refused; keep the sender out of them.
     *
     * @return array<string, mixed>
     *
     * @throws LogicException always.
     */
    public function __serialize(): array
    {
        throw new LogicException('The Discord sender holds a secret and is not serialized.');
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
     * Discord reads these characters as Markdown, "<" as the start of a
     * mention or timestamp tag, and "#", "-", "+" and "1." at the start of
     * a line as a heading or a list.
     *
     * A link (a site's URL in its name, say) is left as it is: Discord
     * links it before it reads Markdown, so a backslash in it would end up
     * in the link. It shows no preview (SUPPRESS_EMBEDS), and pings no one
     * (allowed_mentions), whatever it holds.
     */
    private static function escape(string $text): string
    {
        $parts = preg_split('~(https?://[^\s<>]+)~i', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        foreach ($parts as $i => $part) {
            // The odd parts are the links.
            if ($i % 2 === 0) {
                $parts[$i] = (string) preg_replace('/([\\\\*_~`|<>\[\]])/', '\\\\$1', $part);
            }
        }

        $text = implode('', $parts);

        // A digit is no Markdown escape, so "1." becomes "1\.".
        return (string) preg_replace(['/^([ \t]*)([#+-])/m', '/^([ \t]*\d+)\./m'], ['$1\\\\$2', '$1\\\\.'], $text);
    }
}
