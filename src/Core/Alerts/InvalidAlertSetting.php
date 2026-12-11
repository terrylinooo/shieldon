<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;

/**
 * An alert setting is malformed: a sender's webhook URL, bot token or chat
 * id, a channel's name, the kinds SendBanAlerts alerts about,
 * AlertComposer's time zone, or AlertThrottle's window, lookback or scope.
 *
 * The message says which setting is wrong and never quotes a secret, so it
 * is safe to log and to show. $key names the setting at fault, so a check
 * can point at it without reading the message: the key
 * AlertChannels::fromSettings() reads ("slack_webhook_url",
 * "telegram_bot_token", ...) for a sender's setting, the constructor's
 * argument ("window", "lookback", "scope", "timezone", "kinds") otherwise,
 * and null for a channel's name, which is no setting.
 */
final class InvalidAlertSetting extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?string $key = null)
    {
        parent::__construct($message);
    }
}
