<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Settings;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use SensitiveParameter;
use Shieldon\Core\Contracts\SecretBox;
use Shieldon\Core\Settings\UnreadableSecret;

/**
 * Seals the credentials stored as settings with Laravel's encrypter
 * (AES-256 with a MAC, keyed by APP_KEY). The encrypter also tries the
 * keys in APP_PREVIOUS_KEYS, so a rotated key keeps opening them while
 * the old one is listed there; without it, the stored credentials must
 * be entered again, and shieldon:doctor says which.
 */
final readonly class EncrypterSecretBox implements SecretBox
{
    public function __construct(private StringEncrypter $encrypter) {}

    public function seal(#[SensitiveParameter] string $secret): string
    {
        return $this->encrypter->encryptString($secret);
    }

    public function open(string $sealed): string
    {
        try {
            return $this->encrypter->decryptString($sealed);
        } catch (DecryptException $e) {
            // DecryptException's message is safe, but say what to do.
            throw UnreadableSecret::sealedElsewhere(null, $e);
        }
    }
}
