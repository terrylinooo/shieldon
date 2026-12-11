<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use SensitiveParameter;
use Shieldon\Core\Settings\UnreadableSecret;

/**
 * Seals the credentials stored as settings (SettingType::Secret), so the
 * settings store and its cache hold them encrypted, and opens them again
 * for the code that needs them. Laravel seals with its encrypter, keyed
 * by APP_KEY.
 */
interface SecretBox
{
    /**
     * The secret, encrypted and authenticated, as a string a settings store keeps.
     */
    public function seal(#[SensitiveParameter] string $secret): string;

    /**
     * The secret sealed by seal().
     *
     * @throws UnreadableSecret when it was sealed with another key or altered; its message never holds the value.
     */
    public function open(string $sealed): string;
}
