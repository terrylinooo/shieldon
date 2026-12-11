<?php

declare(strict_types=1);

namespace Shieldon\Core\Branding;

use Shieldon\Core\Enums\LogoFormat;
use Shieldon\Core\Enums\LogoProblem;

/**
 * A custom logo for an admin panel: the bytes of a PNG, JPEG, WebP or SVG
 * image, checked by their content. The file's name and the type a browser
 * declared for it are never trusted, so a script renamed logo.png is
 * refused and a PNG named logo.svg is kept as a PNG.
 *
 * An SVG can carry script. A panel must therefore show a logo only through
 * <img>, where SVG never runs script, and serve it with its own
 * Content-Type, nosniff and a sandboxing Content-Security-Policy, so that
 * opening its address directly runs nothing either. Refusing SVGs with
 * scripts, event handlers, declarations or embedded documents here is a
 * further layer, not the guarantee.
 */
final readonly class Logo
{
    /** 256 KB. */
    public const MAX_BYTES = 262_144;

    /**
     * Anything in an SVG that can run script, load a document or expand
     * entities. Matched case-insensitively against the whole file.
     */
    private const UNSAFE_SVG = [
        '/<\s*script\b/i',
        '/<\s*(?:foreignObject|iframe|embed|object|handler|listener)\b/i',
        '/[\s\/"\']on[a-z]+\s*=/i',
        '/(?:java|vb)script\s*:/i',
        '/<!(?!--|\[CDATA\[)/i',
        '/<\?(?!xml\s)/i',
    ];

    private function __construct(public LogoFormat $format, public string $bytes) {}

    /**
     * @throws InvalidLogo when the bytes are larger than $maxBytes, are not an image in one of the formats, or are an SVG that could run script.
     */
    public static function fromBytes(string $bytes, int $maxBytes = self::MAX_BYTES): self
    {
        if (strlen($bytes) > $maxBytes) {
            throw new InvalidLogo(LogoProblem::TooLarge, sprintf('The logo must be at most %d bytes, %d given.', $maxBytes, strlen($bytes)));
        }

        $format = self::raster($bytes) ?? (self::isSvg($bytes) ? LogoFormat::Svg : null);

        if ($format === null) {
            throw new InvalidLogo(LogoProblem::Unsupported, 'The logo must be a PNG, JPEG, WebP or SVG image.');
        }

        if ($format === LogoFormat::Svg) {
            foreach (self::UNSAFE_SVG as $pattern) {
                if (preg_match($pattern, $bytes) === 1) {
                    throw new InvalidLogo(LogoProblem::UnsafeSvg, 'The SVG logo must not contain scripts, event handlers, declarations or embedded documents.');
                }
            }
        }

        return new self($format, $bytes);
    }

    public function mimeType(): string
    {
        return $this->format->mimeType();
    }

    /**
     * A short fingerprint of the bytes, which changes whenever the logo
     * does; a URL that carries it can be cached for good.
     */
    public function version(): string
    {
        return substr(hash('sha256', $this->bytes), 0, 16);
    }

    /**
     * The raster format the image decoder finds in the bytes, if any.
     */
    private static function raster(string $bytes): ?LogoFormat
    {
        // A truncated or malformed file makes the decoder warn, an empty
        // one even through @.
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        return match ($info[2]) {
            IMAGETYPE_PNG => LogoFormat::Png,
            IMAGETYPE_JPEG => LogoFormat::Jpeg,
            IMAGETYPE_WEBP => LogoFormat::Webp,
            default => null,
        };
    }

    /**
     * UTF-8 text whose root element is an <svg> in the SVG namespace,
     * after an optional XML declaration, comments and document type. A
     * document type (SVG 1.1 exports carry one) still makes it an SVG, so
     * that it is refused as unsafe, for the right reason, rather than as
     * not an SVG at all.
     */
    private static function isSvg(string $bytes): bool
    {
        if (preg_match('//u', $bytes) !== 1) {
            return false;
        }

        $text = str_starts_with($bytes, "\u{FEFF}") ? substr($bytes, 3) : $bytes;

        return preg_match('/\A\s*(?:<\?xml\s[^>]*\?>\s*)?(?:(?:<!--.*?-->|<!DOCTYPE[^>\[]*(?:\[.*?\])?\s*>)\s*)*<svg[\s>]/s', $text) === 1
            && str_contains($text, 'http://www.w3.org/2000/svg');
    }
}
