<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;

/**
 * An alert setting is malformed: a sender's webhook URL, bot token or chat
 * id, a channel's name, AlertComposer's time zone, or AlertThrottle's
 * window, lookback or scope.
 *
 * The message says which setting is wrong and never quotes a secret, so it
 * is safe to log and to show.
 */
final class InvalidAlertSetting extends InvalidArgumentException {}
