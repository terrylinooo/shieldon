<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

use InvalidArgumentException;

/**
 * When a temporary ban becomes a permanent one (2.x "failed attempts in a
 * row", data circle).
 *
 * A temporarily banned visitor who keeps sending requests, each at most
 * $within seconds after the previous one, is a script rather than a person
 * reading a challenge page. After $attempts such requests the ban becomes
 * permanent. A pause longer than $resetAfter seconds starts the count over.
 * 2.x defaults: 10 attempts, 5 seconds, 1800 seconds.
 */
final readonly class Escalation
{
    /**
     * @throws InvalidArgumentException when a value is below one or $resetAfter is below $within.
     */
    public function __construct(
        public int $attempts = 10,
        public int $within = 5,
        public int $resetAfter = 1800,
    ) {
        foreach (['attempts' => $attempts, 'within' => $within, 'resetAfter' => $resetAfter] as $name => $value) {
            if ($value < 1) {
                throw new InvalidArgumentException(sprintf('Escalation %s must be at least 1, %d given.', $name, $value));
            }
        }

        if ($resetAfter < $within) {
            throw new InvalidArgumentException('Escalation resetAfter must not be shorter than within.');
        }
    }
}
