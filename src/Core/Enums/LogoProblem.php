<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Why a file was refused as a logo (Branding\InvalidLogo::$problem), so a
 * form can word the refusal in the reader's language.
 */
enum LogoProblem: string
{
    /** Larger than the limit. */
    case TooLarge = 'too_large';

    /** Not a PNG, JPEG, WebP or SVG image, whatever its name or declared type. */
    case Unsupported = 'unsupported';

    /** An SVG with scripts, event handlers, declarations or embedded documents. */
    case UnsafeSvg = 'unsafe_svg';
}
