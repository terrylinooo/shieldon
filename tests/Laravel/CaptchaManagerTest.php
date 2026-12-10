<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Captcha\ReCaptcha;
use Shieldon\Core\Captcha\ReCaptchaV3;
use Shieldon\Core\Captcha\Turnstile;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Captcha\HttpFormPoster;

it('builds the image CAPTCHA by default', function () {

    expect($this->app->make(CaptchaManager::class)->captcha())->toBeInstanceOf(ImageCaptcha::class);
});

it('needs a key for the image CAPTCHA', function () {
    config()->set('app.key', '');

    $this->app->make(CaptchaManager::class)->captcha('image');
})->throws(RuntimeException::class, 'APP_KEY');

it('accepts an explicit image CAPTCHA secret', function () {
    config()->set('app.key', '');
    config()->set('shieldon.captcha.drivers.image.secret', str_repeat('s', 32));

    expect($this->app->make(CaptchaManager::class)->captcha('image'))->toBeInstanceOf(ImageCaptcha::class);
});

it('builds the provider drivers from their keys', function (string $driver, string $class) {
    config()->set('shieldon.captcha.driver', $driver);
    config()->set("shieldon.captcha.drivers.{$driver}.site_key", 'site');
    config()->set("shieldon.captcha.drivers.{$driver}.secret_key", 'secret');

    expect($this->app->make(CaptchaManager::class)->captcha())->toBeInstanceOf($class);
})->with([
    ['recaptcha', ReCaptcha::class],
    ['recaptcha_v3', ReCaptchaV3::class],
    ['turnstile', Turnstile::class],
]);

it('fails when a provider has no keys', function (string $driver) {
    $this->app->make(CaptchaManager::class)->captcha($driver);
})->with(['recaptcha', 'recaptcha_v3', 'turnstile'])->throws(InvalidArgumentException::class, 'key must not be empty');

it('checks the reCAPTCHA v3 options', function () {
    config()->set('shieldon.captcha.drivers.recaptcha_v3', ['site_key' => 'site', 'secret_key' => 'secret', 'min_score' => 'high']);

    $this->app->make(CaptchaManager::class)->captcha('recaptcha_v3');
})->throws(InvalidArgumentException::class, 'shieldon.captcha.drivers.recaptcha_v3.min_score must be a number.');

it('refuses an unknown driver or one that is not a CAPTCHA', function () {
    $manager = $this->app->make(CaptchaManager::class);
    $manager->extend('broken', fn () => new stdClass);

    expect(fn () => $manager->captcha('missing'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $manager->captcha('broken'))->toThrow(UnexpectedValueException::class);
});

it('tells whether a driver can be used before it is switched to', function () {
    $manager = $this->app->make(CaptchaManager::class);
    $manager->extend('broken', fn () => new stdClass);

    $manager->assertUsable('image');

    expect(fn () => $manager->assertUsable('missing'))->toThrow(InvalidArgumentException::class, 'The CAPTCHA driver "missing" cannot be used:')
        ->and(fn () => $manager->assertUsable('turnstile'))->toThrow(InvalidArgumentException::class, 'key must not be empty')
        ->and(fn () => $manager->assertUsable('broken'))->toThrow(InvalidArgumentException::class, 'The CAPTCHA driver "broken" must implement '.CaptchaInterface::class.'.');
});

it('verifies provider tokens through the Laravel HTTP client', function () {
    Http::fake(['www.google.com/*' => Http::response(['success' => true])]);
    config()->set('shieldon.captcha.drivers.recaptcha', ['site_key' => 'site', 'secret_key' => 'secret']);

    $passed = $this->app->make(CaptchaManager::class)->captcha('recaptcha')
        ->verify(new Visitor('192.0.2.1'), ['g-recaptcha-response' => 'token']);

    expect($passed)->toBeTrue()
        ->and($this->app->make(FormPoster::class))->toBeInstanceOf(HttpFormPoster::class);
    Http::assertSent(fn (ClientRequest $request) => $request->url() === ReCaptcha::VERIFY_URL
        && $request->isForm()
        && $request->data() === ['secret' => 'secret', 'response' => 'token', 'remoteip' => '192.0.2.1']);
});

it('returns nothing when the provider fails or cannot be reached', function (mixed $reply) {
    Http::fake(['*' => $reply]);

    expect($this->app->make(FormPoster::class)->post('https://example.com/verify', ['a' => 'b']))->toBeNull();
})->with([
    'server error' => fn () => Http::response(['success' => true], 500),
    'not JSON' => fn () => Http::response('<html>', 200),
    'JSON scalar' => fn () => Http::response('true', 200),
    'unreachable' => fn () => Http::failedConnection(),
]);
