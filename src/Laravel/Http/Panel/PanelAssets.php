<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Routing\UrlGenerator;

/**
 * The admin panel's built files, as shieldon:install publishes them to
 * public/vendor/shieldon, read from Vite's manifest.
 *
 * The host app never needs Node: the files are built in the package and
 * copied. After an upgrade the copies are stale until they are published
 * again, which isStale() tells the shell to point out.
 */
final readonly class PanelAssets
{
    public const PUBLIC_PATH = 'vendor/shieldon';

    public const ENTRY = 'src/main.tsx';

    private const MANIFEST = 'manifest.json';

    /**
     * The favicons, the Shieldon logo's shield and elephant: the vector mark,
     * a 32-pixel PNG for browsers without SVG favicons and a 180-pixel PNG on
     * white for phones, both rendered from the vector. Vite copies them from
     * resources/panel/public under fixed names, beside the manifest.
     */
    private const VECTOR_ICON = 'favicon.svg';

    private const ICON = 'favicon-32.png';

    private const TOUCH_ICON = 'apple-touch-icon.png';

    /**
     * @param  string  $publishedDirectory  Where the files are served from, public/vendor/shieldon.
     * @param  string  $packageDirectory  The package's own built files.
     */
    public function __construct(
        private UrlGenerator $urls,
        private string $publishedDirectory,
        private string $packageDirectory,
    ) {}

    /**
     * Whether the published files are there to serve.
     */
    public function isPublished(): bool
    {
        return $this->entry() !== null;
    }

    /**
     * Whether the published files differ from the package's.
     */
    public function isStale(): bool
    {
        $published = @file_get_contents($this->publishedDirectory.'/'.self::MANIFEST);
        $package = @file_get_contents($this->packageDirectory.'/'.self::MANIFEST);

        return is_string($published) && is_string($package) && $published !== $package;
    }

    /**
     * The URL of the entry script.
     */
    public function script(): ?string
    {
        $entry = $this->entry();

        return $entry === null ? null : $this->url($entry['file']);
    }

    /**
     * The URLs of the stylesheets.
     *
     * @return list<string>
     */
    public function styles(): array
    {
        return array_map($this->url(...), $this->entry()['css'] ?? []);
    }

    /**
     * The URL of the browser tab's icon as a vector, sharp at any size.
     */
    public function vectorIcon(): string
    {
        return $this->url(self::VECTOR_ICON);
    }

    /**
     * The URL of the browser tab's icon, 32 pixels square, for a browser
     * that cannot show an SVG one.
     */
    public function icon(): string
    {
        return $this->url(self::ICON);
    }

    /**
     * The URL of the icon a phone shows for a bookmark on its home screen,
     * 180 pixels square.
     */
    public function touchIcon(): string
    {
        return $this->url(self::TOUCH_ICON);
    }

    private function url(string $file): string
    {
        return $this->urls->asset(self::PUBLIC_PATH.'/'.ltrim($file, '/'));
    }

    /**
     * @return array{file: string, css: list<string>}|null
     */
    private function entry(): ?array
    {
        $json = @file_get_contents($this->publishedDirectory.'/'.self::MANIFEST);
        $manifest = is_string($json) ? json_decode($json, true) : null;
        $entry = is_array($manifest) ? ($manifest[self::ENTRY] ?? null) : null;

        if (! is_array($entry) || ! is_string($entry['file'] ?? null)) {
            return null;
        }

        $css = is_array($entry['css'] ?? null) ? array_values(array_filter($entry['css'], is_string(...))) : [];

        return ['file' => $entry['file'], 'css' => $css];
    }
}
