<?php

declare(strict_types=1);

use Shieldon\Core\Branding\InvalidLogo;
use Shieldon\Core\Branding\Logo;
use Shieldon\Core\Enums\LogoFormat;
use Shieldon\Core\Enums\LogoProblem;
use Shieldon\Tests\Core\Fakes\LogoFiles;

function logoProblem(string $bytes, int $max = Logo::MAX_BYTES): ?LogoProblem
{
    try {
        Logo::fromBytes($bytes, $max);
    } catch (InvalidLogo $e) {
        return $e->problem;
    }

    return null;
}

it('accepts PNG, JPEG, WebP and SVG images by their content', function (string $bytes, LogoFormat $format, string $mime) {
    $logo = Logo::fromBytes($bytes);

    expect($logo->format)->toBe($format)
        ->and($logo->mimeType())->toBe($mime)
        ->and($logo->bytes)->toBe($bytes);
})->with([
    'png' => [fn () => LogoFiles::png(), LogoFormat::Png, 'image/png'],
    'jpeg' => [fn () => LogoFiles::jpeg(), LogoFormat::Jpeg, 'image/jpeg'],
    'webp' => [fn () => LogoFiles::webp(), LogoFormat::Webp, 'image/webp'],
    'svg' => [LogoFiles::SVG, LogoFormat::Svg, 'image/svg+xml'],
    'svg with a declaration, comments, a BOM and CSS' => [
        "\u{FEFF}<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!-- Made by hand -->\n<svg width=\"40\" height=\"10\" xmlns=\"http://www.w3.org/2000/svg\"><style><![CDATA[rect{fill:#123}]]></style><rect width=\"40\" height=\"10\"/></svg>",
        LogoFormat::Svg,
        'image/svg+xml',
    ],
]);

it('refuses other files whatever they claim to be', function (string $bytes) {
    expect(logoProblem($bytes))->toBe(LogoProblem::Unsupported);
})->with([
    'empty' => [''],
    'gif' => [fn () => LogoFiles::gif()],
    'html' => ['<html><body><script>alert(1)</script></body></html>'],
    'php' => ['<?php echo "hi";'],
    'a png signature and nothing else' => ["\x89PNG\r\n\x1a\n"],
    'a jpeg truncated after its header' => [fn () => substr(LogoFiles::jpeg(), 0, 20)],
    'svg without its namespace' => ['<svg viewBox="0 0 1 1"></svg>'],
    'svg inside another element' => ['<html><svg xmlns="http://www.w3.org/2000/svg"></svg></html>'],
    'svg that is not UTF-8' => ["<svg xmlns=\"http://www.w3.org/2000/svg\"><text>\xff</text></svg>"],
    'text that mentions svg' => ['hello <svg xmlns="http://www.w3.org/2000/svg"/>'],
]);

it('refuses an SVG that could run script, load a document or expand entities', function (string $inner) {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'.$inner.'</svg>';

    expect(logoProblem($svg))->toBe(LogoProblem::UnsafeSvg);
})->with([
    'script' => ['<script>alert(1)</script>'],
    'script with odd case and space' => ['< SCRIPT href="x.js"/>'],
    'event handler' => ['<rect width="10" height="10" onload="alert(1)"/>'],
    'event handler after a slash' => ['<rect/onclick=alert(1)>'],
    'javascript link' => ['<a href="JavaScript:alert(1)"><rect width="1" height="1"/></a>'],
    'vbscript link' => ['<a href="vbscript :x"/>'],
    'foreignObject' => ['<foreignObject><div xmlns="http://www.w3.org/1999/xhtml">x</div></foreignObject>'],
    'iframe' => ['<iframe src="https://example.com"/>'],
    'embed' => ['<embed src="x"/>'],
    'object' => ['<object data="x"/>'],
    'handler' => ['<handler type="application/ecmascript">x</handler>'],
    'processing instruction' => ['<?xml-stylesheet href="x.css"?>'],
]);

it('refuses an SVG with a document type as unsafe, since it can declare entities', function (string $svg) {
    expect(logoProblem($svg))->toBe(LogoProblem::UnsafeSvg);
})->with([
    'internal subset with an entity' => ['<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a "aaaa">]><svg xmlns="http://www.w3.org/2000/svg">&a;</svg>'],
    'SVG 1.1 export' => ["<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<!-- Generator: Adobe Illustrator 16.0.0, SVG Export Plug-In -->\n<!DOCTYPE svg PUBLIC \"-//W3C//DTD SVG 1.1//EN\" \"http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd\">\n<svg version=\"1.1\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 10 10\"><rect width=\"10\" height=\"10\"/></svg>"],
    'entity inside the root' => ['<svg xmlns="http://www.w3.org/2000/svg"><!ENTITY a "x"></svg>'],
]);

it('refuses a file over the limit before looking at it', function () {
    $png = LogoFiles::png();

    expect(logoProblem($png, strlen($png) - 1))->toBe(LogoProblem::TooLarge)
        ->and(logoProblem($png, strlen($png)))->toBeNull()
        ->and(logoProblem(str_repeat('a', Logo::MAX_BYTES + 1)))->toBe(LogoProblem::TooLarge);

    expect(fn () => Logo::fromBytes($png, 10))->toThrow(InvalidLogo::class, 'The logo must be at most 10 bytes, '.strlen($png).' given.');
});

it('has a version that changes with the bytes', function () {
    $one = Logo::fromBytes(LogoFiles::SVG);
    $two = Logo::fromBytes(str_replace('#08796d', '#175eaa', LogoFiles::SVG));

    expect($one->version())->toMatch('/^[0-9a-f]{16}$/')
        ->and($one->version())->toBe(Logo::fromBytes(LogoFiles::SVG)->version())
        ->and($two->version())->not->toBe($one->version());
});
