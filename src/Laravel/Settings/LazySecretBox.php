<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Settings;

use Closure;
use SensitiveParameter;
use Shieldon\Core\Contracts\SecretBox;

/**
 * A SecretBox resolved on first use, so a change that stores no
 * credential never needs the encrypter (nor APP_KEY).
 */
final class LazySecretBox implements SecretBox
{
    private ?SecretBox $box = null;

    /**
     * @param  Closure(): SecretBox  $resolve
     */
    public function __construct(private readonly Closure $resolve) {}

    public function seal(#[SensitiveParameter] string $secret): string
    {
        return $this->box()->seal($secret);
    }

    public function open(string $sealed): string
    {
        return $this->box()->open($sealed);
    }

    private function box(): SecretBox
    {
        return $this->box ??= ($this->resolve)();
    }
}
