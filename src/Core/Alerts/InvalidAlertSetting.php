<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;

/**
 * A sender was given a malformed webhook URL, bot token or chat id.
 *
 * The message says which setting is wrong and never quotes it, so it is
 * safe to log and to show.
 */
final class InvalidAlertSetting extends InvalidArgumentException {}
