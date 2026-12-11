<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use LogicException;
use SensitiveParameter;

/**
 * A webhook URL or bot token, kept out of what PHP would print or store.
 *
 * var_dump() and print_r() show "[redacted]", and serialize() is refused,
 * since the serialized value would hold the secret in clear, for a cache
 * or a debugging tool to keep: build the sender again from the
 * configuration instead. var_export() and an (array) cast cannot be
 * refused; keep senders out of them. A sender of your own keeps its secret
 * in one too, and is covered the same way.
 */
final readonly class Secret
{
    public function __construct(#[SensitiveParameter] private string $value) {}

    /**
     * The secret itself, for the request that needs it; never log it.
     */
    public function reveal(): string
    {
        return $this->value;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws LogicException always.
     */
    public function __serialize(): array
    {
        throw new LogicException('An alert secret (a webhook URL or bot token) is not serialized; build the sender again from the configuration.');
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => '[redacted]'];
    }
}
