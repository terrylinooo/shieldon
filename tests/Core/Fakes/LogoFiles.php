<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

/**
 * Tiny real images (2 x 1 pixels) and SVGs for the logo tests.
 */
final class LogoFiles
{
    public const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" fill="#08796d"/></svg>';

    public static function png(): string
    {
        return self::decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABAQMAAADO7O3JAAAAA1BMVEUKfW/tccN+AAAACklEQVQI12NgAAAAAgAB4iG8MwAAAABJRU5ErkJggg==');
    }

    public static function jpeg(): string
    {
        return self::decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYWGDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCAABAAIDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAX/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAwX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCWAZFf/9k=');
    }

    public static function webp(): string
    {
        return self::decode('UklGRjYAAABXRUJQVlA4ICoAAABwAQCdASoCAAEAAgA0JaACdAFAAAD+71EuBJWrC9/87B/96P/THqIAAAA=');
    }

    public static function gif(): string
    {
        return self::decode('R0lGODlhAgABAPAAAAp9bwAAACH5BAAAAAAALAAAAAACAAEAAAICBAoAOw==');
    }

    private static function decode(string $base64): string
    {
        return (string) base64_decode($base64, true);
    }
}
