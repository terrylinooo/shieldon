<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Captcha;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Manager;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Captcha\ProofOfWorkCaptcha;
use Shieldon\Core\Captcha\ReCaptcha;
use Shieldon\Core\Captcha\ReCaptchaV3;
use Shieldon\Core\Captcha\SliderCaptcha;
use Shieldon\Core\Captcha\Turnstile;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Support\Options;
use Throwable;
use UnexpectedValueException;

/**
 * Builds the CAPTCHA drivers from config/shieldon.php: "image", "pow",
 * "recaptcha", "recaptcha_v3" and "turnstile".
 *
 * Add your own in a service provider and select it with
 * shieldon.captcha.driver:
 *
 *     $this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new MyHCaptcha(...));
 *
 * A driver is built the first time a challenge needs it, so a provider's
 * missing keys only fail when a visitor is challenged.
 */
final class CaptchaManager extends Manager
{
    /** The drivers this manager builds itself. */
    public const BUILT_IN = ['image', 'pow', 'slider', 'recaptcha', 'recaptcha_v3', 'turnstile'];

    /**
     * shieldon.captcha.driver, which may be changed at run time.
     */
    public function getDefaultDriver(): string
    {
        return Options::of($this->container->make(Settings::class), 'captcha')->string('driver', 'image');
    }

    /**
     * The names shieldon.captcha.driver may take: the built-in drivers,
     * those configured under shieldon.captcha.drivers and those added
     * with extend(), in that order.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $configured = $this->config->get('shieldon.captcha.drivers', []);

        return array_values(array_unique([
            ...self::BUILT_IN,
            ...(is_array($configured) ? array_map(strval(...), array_keys($configured)) : []),
            ...array_map(strval(...), array_keys($this->customCreators)),
        ]));
    }

    /**
     * The configured CAPTCHA, or the one named.
     */
    public function captcha(?string $name = null): CaptchaInterface
    {
        $driver = $this->driver($name);

        if (! $driver instanceof CaptchaInterface) {
            throw new UnexpectedValueException(sprintf(
                'The CAPTCHA driver "%s" must implement %s.', $name ?? $this->getDefaultDriver(), CaptchaInterface::class,
            ));
        }

        return $driver;
    }

    /**
     * Build the driver named, without keeping it, and render its form once
     * for a dummy visitor (as shieldon:doctor does), to learn whether it
     * can be used: an unknown name, missing keys, a missing APP_KEY or a
     * driver whose form fails (GD missing, an unreadable script) is refused
     * here rather than shown as an error to the first challenged visitor.
     * Used before shieldon.captcha.driver is changed at run time.
     *
     * @throws InvalidArgumentException when the driver cannot be used.
     */
    public function assertUsable(string $name): void
    {
        try {
            $driver = $this->createDriver($name);

            if ($driver instanceof CaptchaInterface) {
                $driver->form(new Visitor('127.0.0.1'), new FormOptions('en'));
            }
        } catch (Throwable $e) {
            throw new InvalidArgumentException(sprintf('The CAPTCHA driver "%s" cannot be used: %s', $name, $e->getMessage()), 0, $e);
        }

        if (! $driver instanceof CaptchaInterface) {
            throw new InvalidArgumentException(sprintf('The CAPTCHA driver "%s" must implement %s.', $name, CaptchaInterface::class));
        }
    }

    protected function createImageDriver(): ImageCaptcha
    {
        $options = $this->driverOptions('image');

        return new ImageCaptcha(
            $this->secret($options, 'image', 'image'),
            $this->container->make(CounterStore::class),
            $this->container->make(Clock::class),
            length: $options->int('length', 6),
            ttl: $options->int('ttl', 600),
            width: $options->int('width', 200),
            height: $options->int('height', 64),
            alphabet: $options->string('alphabet', 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'),
        );
    }

    protected function createPowDriver(): ProofOfWorkCaptcha
    {
        $options = $this->driverOptions('pow');

        return new ProofOfWorkCaptcha(
            $this->secret($options, 'pow', 'proof-of-work'),
            $this->container->make(CounterStore::class),
            $this->container->make(Clock::class),
            maxNumber: $options->int('max_number', ProofOfWorkCaptcha::DEFAULT_MAX_NUMBER),
            ttl: $options->int('ttl', 300),
        );
    }

    protected function createSliderDriver(): SliderCaptcha
    {
        $options = $this->driverOptions('slider');
        $backgrounds = $options->strings('backgrounds');
        $cache = $options->nullableString('cache_path', self::sliderCachePath());

        // Only what serves pages writes the copies (and makes the
        // directory): a command such as shieldon:doctor, run as a deploy
        // user or root, would leave files and a directory the web
        // server's user cannot use. A long-lived worker on the CLI SAPI
        // (Octane) keeps its copy in the process, which is enough there.
        if ($this->container instanceof Application && $this->container->runningInConsole()) {
            $cache = null;
        }

        return new SliderCaptcha(
            $this->secret($options, 'slider', 'slider'),
            $this->container->make(CounterStore::class),
            $this->container->make(Clock::class),
            width: $options->int('width', 320),
            height: $options->int('height', 160),
            pieceSize: $options->int('piece_size', 50),
            tolerance: $options->int('tolerance', 4),
            ttl: $options->int('ttl', 300),
            minDuration: $options->int('min_duration', 300),
            backgrounds: $backgrounds,
            maxMisses: $options->int('max_misses', 3),
            missWindow: $options->int('miss_window', 600),
            // Clients are counted as the filters count them.
            ipv6Prefix: Options::of($this->container->make(Settings::class))->int('ipv6_prefix', 64),
            cacheDirectory: $cache,
        );
    }

    /**
     * Where the slider keeps its backgrounds' scaled copies unless
     * slider.cache_path says otherwise: beside the framework's file cache.
     */
    public static function sliderCachePath(): string
    {
        return storage_path('framework/cache/shieldon');
    }

    protected function createRecaptchaDriver(): ReCaptcha
    {
        $options = $this->driverOptions('recaptcha');

        return new ReCaptcha($this->poster(), $options->string('site_key', ''), $options->string('secret_key', ''));
    }

    protected function createRecaptchaV3Driver(): ReCaptchaV3
    {
        $options = $this->driverOptions('recaptcha_v3');

        return new ReCaptchaV3(
            $this->poster(),
            $options->string('site_key', ''),
            $options->string('secret_key', ''),
            minScore: $options->float('min_score', 0.5),
            action: $options->string('action', 'shieldon_challenge'),
        );
    }

    protected function createTurnstileDriver(): Turnstile
    {
        $options = $this->driverOptions('turnstile');

        return new Turnstile($this->poster(), $options->string('site_key', ''), $options->string('secret_key', ''));
    }

    private function poster(): FormPoster
    {
        return $this->container->make(FormPoster::class);
    }

    /**
     * The key for a self-hosted driver's HMACs: its "secret" option as it
     * is (SHIELDON_CAPTCHA_SECRET, shared by the image and proof-of-work
     * drivers by default), or else one derived from APP_KEY for that
     * driver alone. A token of one driver means nothing to another either
     * way, since each driver puts its own label in what it signs.
     *
     * @param  string  $label  The driver as error messages name it.
     */
    private function secret(Options $options, string $driver, string $label): string
    {
        $secret = $options->nullableString('secret');

        if ($secret !== null && $secret !== '') {
            return $secret;
        }

        $key = $this->config->get('app.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException(sprintf('The %s CAPTCHA needs APP_KEY or shieldon.captcha.drivers.%s.secret.', $label, $driver));
        }

        return hash_hmac('sha256', 'shieldon-'.$driver.'-captcha', $key, true);
    }

    private function options(): Options
    {
        return Options::from($this->config, 'captcha');
    }

    private function driverOptions(string $name): Options
    {
        return $this->options()->section('drivers')->section($name);
    }
}
