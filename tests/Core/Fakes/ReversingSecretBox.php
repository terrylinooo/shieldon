<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Settings\UnreadableSecret;

/**
 * A SecretBox for tests: "sealed:" and the secret reversed. Anything
 * else cannot be opened.
 */
final class ReversingSecretBox implements SecretBox
{
    public function seal(string $secret): string
    {
        return 'sealed:'.strrev($secret);
    }

    public function open(string $sealed): string
    {
        return str_starts_with($sealed, 'sealed:') ? strrev(substr($sealed, 7)) : throw UnreadableSecret::sealedElsewhere();
    }
}
