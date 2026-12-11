<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use RuntimeException;
use SensitiveParameter;

/**
 * An alert channel could not be reached or refused the alert.
 *
 * The message names the channel and, when there is one, the HTTP status
 * and the service's own explanation ("Bad Request: chat not found"). It
 * never holds the webhook URL, the bot token or the client's own error,
 * which may quote them, so it is safe to log and to show.
 */
final class AlertFailed extends RuntimeException
{
    /**
     * The longest explanation kept from the service's answer.
     */
    public const MAX_DETAIL = 200;

    /**
     * @param  string  $channel  The service ("Slack"), not the name the channel has in AlertChannels ("ops"), which the report closure and the error log give alongside.
     */
    private function __construct(public readonly string $channel, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidRequest(string $channel): self
    {
        return new self($channel, sprintf('%s: the request could not be built; check the webhook URL or token.', $channel));
    }

    /**
     * @param  string  $cause  What went wrong, in a few words free of secrets ("network error"); empty if unknown.
     */
    public static function unreachable(string $channel, string $cause = ''): self
    {
        return new self($channel, sprintf('%s could not be reached%s.', $channel, $cause === '' ? '' : ' ('.$cause.')'));
    }

    /**
     * The service answered with $status. Its explanation is taken from
     * $body: Telegram's "description" or Discord's "message" in JSON, or
     * Slack's one-line plain text. Anything in it that looks like a part
     * of $url (the token, the webhook's secret path) is redacted.
     *
     * @param  string  $body  The answer's body, if it was read.
     * @param  string  $url  The URL the alert was posted to; a secret.
     */
    public static function status(string $channel, int $status, string $body = '', #[SensitiveParameter] string $url = ''): self
    {
        $detail = self::detail($body, $url);

        return new self($channel, sprintf('%s answered with HTTP %d%s', $channel, $status, $detail === '' ? '.' : ': '.$detail));
    }

    private static function detail(string $body, #[SensitiveParameter] string $url): string
    {
        $json = json_decode($body, true);

        $text = match (true) {
            is_array($json) => match (true) {
                is_string($json['description'] ?? null) => $json['description'],
                is_string($json['message'] ?? null) => $json['message'],
                default => '',
            },
            // Plain text, as Slack answers ("invalid_token"); not an HTML error page.
            ! str_contains($body, '<') && ! str_contains(trim($body), "\n") => $body,
            default => '',
        };

        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));

        if ($text === '') {
            return '';
        }

        $text = str_replace(self::secrets($url), '[redacted]', $text);

        return Truncate::to($text, self::MAX_DETAIL);
    }

    /**
     * The URL and the parts of it that may be secret, longest first: every
     * piece of its path and query that is not a plain word, or is long.
     *
     * @return list<string>
     */
    private static function secrets(#[SensitiveParameter] string $url): array
    {
        if ($url === '') {
            return [];
        }

        $rest = (string) parse_url($url, PHP_URL_PATH).'?'.(string) parse_url($url, PHP_URL_QUERY);
        $secrets = [$url];

        foreach (preg_split('~[/?&=:#]+~', $rest, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            if (strlen($piece) >= 20 || (strlen($piece) >= 6 && preg_match('/^[A-Za-z]+$/', $piece) !== 1)) {
                $secrets[] = $piece;
            }
        }

        usort($secrets, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $secrets;
    }
}
