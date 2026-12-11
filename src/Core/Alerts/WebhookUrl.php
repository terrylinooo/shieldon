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
     * @param  string  $key  The setting it comes from, for InvalidAlertSetting::$key: "slack_webhook_url".
     *
     * @throws InvalidAlertSetting when $url is not an https URL with a host, or carries a user name or password (https://user:pass@host/), which var_dump() of a sender would show and an error would not redact; the message leaves the URL out.
     */
    public static function assertHttps(string $what, string $key, #[SensitiveParameter] string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '') {
            throw new InvalidAlertSetting(sprintf('%s must be an https URL.', $what), $key);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidAlertSetting(sprintf('%s must not carry a user name or password; put the credentials in the HTTP client instead.', $what), $key);
        }
    }
}
