<?php

declare(strict_types=1);

namespace Shieldon\Core\Settings;

use RuntimeException;
use Throwable;

/**
 * A stored secret that cannot be opened: it was sealed with another key
 * (Laravel's APP_KEY was rotated, say) or altered, and must be entered
 * again; or there is no SecretBox to open it with. The message names the
 * setting, never the value.
 */
final class UnreadableSecret extends RuntimeException
{
    private function __construct(string $message, public readonly ?string $key, ?Throwable $previous)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The SecretBox could not open it: another key sealed it, or it was altered.
     */
    public static function sealedElsewhere(?string $key = null, ?Throwable $previous = null): self
    {
        return new self(sprintf(
            '%s was stored encrypted with another key (was the encryption key, APP_KEY in Laravel, changed?) or altered: enter it again.',
            self::name($key),
        ), $key, $previous);
    }

    public static function noBox(string $key): self
    {
        return new self(sprintf('%s is stored sealed and needs a SecretBox to be opened.', self::name($key)), $key, null);
    }

    /**
     * The same failure, naming the setting.
     */
    public function forKey(string $key): self
    {
        return self::sealedElsewhere($key, $this->getPrevious());
    }

    private static function name(?string $key): string
    {
        return $key === null ? 'A stored secret' : sprintf('Setting "%s"', $key);
    }
}
