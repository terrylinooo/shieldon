<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Captcha;

use Illuminate\Support\Manager;
use InvalidArgumentException;
use RuntimeException;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Captcha\ReCaptcha;
use Shieldon\Core\Captcha\ReCaptchaV3;
use Shieldon\Core\Captcha\Turnstile;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Settings\Settings;
use Shieldon\Laravel\Support\Options;
use Throwable;
use UnexpectedValueException;

/**
 * Builds the CAPTCHA drivers from config/shieldon.php: "image",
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
    public const BUILT_IN = ['image', 'recaptcha', 'recaptcha_v3', 'turnstile'];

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
     * Build the driver named, without keeping it, to learn whether it can
     * be used: an unknown name, missing keys or a missing APP_KEY fail
     * here. Used before shieldon.captcha.driver is changed at run time.
     *
     * @throws InvalidArgumentException when the driver cannot be built.
     */
    public function assertUsable(string $name): void
    {
        try {
            $driver = $this->createDriver($name);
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
        $secret = $options->nullableString('secret');
        $secret = $secret === '' ? null : $secret;

        return new ImageCaptcha(
            $secret ?? $this->secretFromAppKey(),
            $this->container->make(CounterStore::class),
            $this->container->make(Clock::class),
            length: $options->int('length', 6),
            ttl: $options->int('ttl', 600),
            width: $options->int('width', 200),
            height: $options->int('height', 64),
            alphabet: $options->string('alphabet', 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'),
        );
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
     * A key for the image CAPTCHA's HMACs, derived from APP_KEY so it
     * differs from every other use of the key.
     */
    private function secretFromAppKey(): string
    {
        $key = $this->config->get('app.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('The image CAPTCHA needs APP_KEY or shieldon.captcha.drivers.image.secret.');
        }

        return hash_hmac('sha256', 'shieldon-image-captcha', $key, true);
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
