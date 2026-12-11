<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Routing\UrlGenerator;
use Shieldon\Core\Branding\Logo;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Which logo the panel shows at the top left: the one uploaded on the
 * Settings screen, else shieldon.panel.logo, else Shieldon's own (url
 * null). The shell hands this to the SPA, and the logo endpoints answer
 * with it.
 */
final readonly class PanelLogo
{
    public function __construct(
        private LogoStore $store,
        private UrlGenerator $urls,
        private Config $config,
        private ExceptionHandler $errors,
    ) {}

    /**
     * @return array{url: string|null, custom: bool, max_bytes: int}
     */
    public function state(): array
    {
        $logo = $this->stored();

        return [
            'url' => $logo === null
                ? $this->configured()
                : $this->urls->route('shieldon.panel.logo', ['v' => $logo->version()], false),
            'custom' => $logo !== null,
            'max_bytes' => Logo::MAX_BYTES,
        ];
    }

    /**
     * The URL of shieldon.panel.logo: an http(s) URL as it is, a path
     * under public/ through asset(). Null when it is not set, or names
     * another scheme (javascript:, data:), which is refused.
     */
    public function configured(): ?string
    {
        $logo = trim((string) Options::from($this->config, 'panel')->nullableString('logo'));

        return match (true) {
            $logo === '' => null,
            preg_match('#^https?://#i', $logo) === 1 => $logo,
            preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $logo) === 1 => null,
            default => $this->urls->asset(ltrim($logo, '/')),
        };
    }

    /**
     * A logo that cannot be read, with the files table not migrated yet
     * say, must not take the whole panel down: Shieldon's logo stands in
     * and the error is reported.
     */
    private function stored(): ?Logo
    {
        try {
            return $this->store->get();
        } catch (Throwable $e) {
            $this->errors->report($e);

            return null;
        }
    }
}
