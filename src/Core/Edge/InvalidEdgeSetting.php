<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use InvalidArgumentException;

/**
 * An edge setting is malformed: a provider's credentials or ids, an
 * address that must never be blocked, the cap, or a provider's name.
 *
 * The message says which setting is wrong and never quotes a secret, so it
 * is safe to log and to show. $key names the setting at fault, so a check
 * can point at it without reading the message: the key
 * EdgeProviders::fromSettings() reads ("cloudflare_api_token", ...) for a
 * provider's setting, the constructor's argument ("max_entries",
 * "never_block", ...) otherwise, and null for a provider's name.
 */
final class InvalidEdgeSetting extends InvalidArgumentException
{
    public function __construct(string $message, public readonly ?string $key = null)
    {
        parent::__construct($message);
    }
}
