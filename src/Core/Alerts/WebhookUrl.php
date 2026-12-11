<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use SensitiveParameter;

/**
 * Checks the URLs the senders are given, without quoting them.
 *
 * @internal
 */
final class WebhookUrl
{
    /**
     * @param  string  $what  What the URL is, for the message: "The Slack webhook URL".
     *
     * @throws InvalidAlertSetting when $url is not an https URL with a host; the message leaves the URL out.
     */
    public static function assertHttps(string $what, #[SensitiveParameter] string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            throw new InvalidAlertSetting(sprintf('%s must be an https URL.', $what));
        }
    }
}
