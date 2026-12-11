<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use RuntimeException;

/**
 * An alert channel could not be reached or refused the alert.
 *
 * The message names the channel and, when there is one, the HTTP status.
 * It never holds the webhook URL, the bot token or the client's own error,
 * which may quote them, so it is safe to log and to show.
 */
final class AlertFailed extends RuntimeException
{
    private function __construct(public readonly string $channel, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidRequest(string $channel): self
    {
        return new self($channel, sprintf('%s: the request could not be built; check the webhook URL or token.', $channel));
    }

    public static function unreachable(string $channel): self
    {
        return new self($channel, sprintf('%s could not be reached.', $channel));
    }

    public static function status(string $channel, int $status): self
    {
        return new self($channel, sprintf('%s answered with HTTP %d.', $channel, $status));
    }
}
