<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * The image formats a custom logo may be in (Branding\Logo).
 */
enum LogoFormat: string
{
    case Png = 'png';

    case Jpeg = 'jpeg';

    case Webp = 'webp';

    case Svg = 'svg';

    /**
     * The Content-Type to serve the logo with.
     */
    public function mimeType(): string
    {
        return match ($this) {
            self::Png => 'image/png',
            self::Jpeg => 'image/jpeg',
            self::Webp => 'image/webp',
            self::Svg => 'image/svg+xml',
        };
    }
}
