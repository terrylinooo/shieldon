<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Captcha\ProofOfWorkCaptcha;
use Shieldon\Core\Captcha\ReCaptcha;
use Shieldon\Core\Captcha\ReCaptchaV3;
use Shieldon\Core\Captcha\SliderCaptcha;
use Shieldon\Core\Captcha\Turnstile;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Captcha\HttpFormPoster;
use Shieldon\Laravel\Support\InvalidConfig;

afterEach(function () {
    Carbon::setTestNow();
});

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

it('builds the proof-of-work CAPTCHA from its options', function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('shieldon.captcha.driver', 'pow');
    config()->set('shieldon.captcha.drivers.pow', ['secret' => null, 'max_number' => 5_000, 'ttl' => 60]);

    $captcha = $this->app->make(CaptchaManager::class)->captcha();

    expect($captcha)->toBeInstanceOf(ProofOfWorkCaptcha::class)
        ->and($captcha->form(new Visitor('192.0.2.1'), new FormOptions))->toContain('data-max="5000"')
        ->toMatch('/name="shieldon_pow_token" value="[a-f0-9]{32}\.1700000060\.5000\./');
});

it('uses the proof-of-work defaults when its options are left out', function () {
    config()->set('shieldon.captcha.drivers.pow', null);

    $captcha = $this->app->make(CaptchaManager::class)->captcha('pow');

    expect($captcha->form(new Visitor('192.0.2.1'), new FormOptions))->toContain('data-max="250000"');
});

it('derives a key of its own for each self-hosted driver', function () {
    $manager = $this->app->make(CaptchaManager::class);
    $secret = fn (string $driver) => (fn () => $this->secret($this->driverOptions($driver), $driver, $driver))->call($manager);

    expect(strlen($secret('pow')))->toBe(32)
        ->and($secret('pow'))->not->toBe($secret('image'))
        ->and($secret('slider'))->not->toBe($secret('pow'))
        ->and($secret('slider'))->not->toBe($secret('image'))
        // The image driver's key is the one it always had, so its tokens
        // issued before an upgrade still pass.
        ->and($secret('image'))->toBe(hash_hmac('sha256', 'shieldon-image-captcha', (string) config('app.key'), true));
});

it('needs a key for the proof-of-work CAPTCHA, or takes its own', function () {
    config()->set('app.key', '');
    $manager = $this->app->make(CaptchaManager::class);

    expect(fn () => $manager->captcha('pow'))->toThrow(RuntimeException::class, 'The proof-of-work CAPTCHA needs APP_KEY or shieldon.captcha.drivers.pow.secret.');

    config()->set('shieldon.captcha.drivers.pow.secret', str_repeat('s', 32));

    expect($this->app->make(CaptchaManager::class)->captcha('pow'))->toBeInstanceOf(ProofOfWorkCaptcha::class);
});

it('checks the proof-of-work options', function () {
    config()->set('shieldon.captcha.drivers.pow.max_number', 10);

    $this->app->make(CaptchaManager::class)->captcha('pow');
})->throws(InvalidArgumentException::class, 'The proof-of-work CAPTCHA difficulty must be between 1000 and 10000000, 10 given.');

it('builds the slider CAPTCHA from its options', function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    $file = tempnam(sys_get_temp_dir(), 'slider').'.png';
    imagepng(imagecreatetruecolor(400, 200), $file);
    config()->set('shieldon.captcha.drivers.slider', [
        'secret' => null, 'width' => 400, 'height' => 200, 'piece_size' => 60, 'tolerance' => 6,
        'ttl' => 60, 'min_duration' => 500, 'backgrounds' => [$file], 'max_misses' => 1, 'miss_window' => 120,
    ]);

    try {
        $html = $this->app->make(CaptchaManager::class)->captcha('slider')->form(new Visitor('192.0.2.1'), new FormOptions);
    } finally {
        unlink($file);
    }

    expect($html)->toContain('data-max="320"')
        ->toContain('width="400" height="200"')
        ->toMatch('/name="shieldon_slider_token" value="[a-f0-9]{32}\.1700000060\./');
});

it('uses the slider defaults when its options are left out', function () {
    config()->set('shieldon.captcha.drivers.slider', null);

    $captcha = $this->app->make(CaptchaManager::class)->captcha('slider');

    expect($captcha)->toBeInstanceOf(SliderCaptcha::class)
        ->and($captcha->form(new Visitor('192.0.2.1'), new FormOptions))->toContain('data-max="252"');
});

it('counts slider misses per client as the filters count them', function () {
    config()->set('shieldon.ipv6_prefix', 48);
    config()->set('shieldon.captcha.drivers.slider', ['max_misses' => 1]);
    $captcha = $this->app->make(CaptchaManager::class)->captcha('slider');
    preg_match('/name="shieldon_slider_token" value="([^"]+)"/', $captcha->form(new Visitor('2001:db8::1'), new FormOptions), $token);

    // A wrong answer from one address of the /48 locks out another.
    $captcha->verify(new Visitor('2001:db8::1'), [
        'shieldon_slider' => '0', 'shieldon_slider_duration' => '1000', 'shieldon_slider_trail' => 'keyboard', 'shieldon_slider_token' => $token[1],
    ]);

    expect($captcha->form(new Visitor('2001:db8:0:ffff::1'), new FormOptions))->toContain('data-locked="true"')
        ->and($captcha->form(new Visitor('2001:db8:1::1'), new FormOptions))->toContain('shieldon_slider_token');
});

it('keeps the slider\'s scaled backgrounds under storage/framework/cache when serving pages, unless told otherwise', function (bool $console, bool $off, int $copies) {
    // Serving pages, as PHP-FPM does, or running a command.
    (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, $console);
    $directory = storage_path('framework/cache/shieldon');
    $existed = is_dir($directory);
    $file = tempnam(sys_get_temp_dir(), 'slider').'.png';
    imagepng(imagecreatetruecolor(2000, 1000), $file);
    config()->set('shieldon.captcha.drivers.slider', ['backgrounds' => [$file], ...($off ? ['cache_path' => null] : [])]);

    try {
        $this->app->make(CaptchaManager::class)->captcha('slider')->form(new Visitor('192.0.2.1'), new FormOptions);
        $kept = glob($directory.'/shieldon-slider-*.png') ?: [];

        expect(CaptchaManager::sliderCachePath())->toBe($directory)
            ->and($kept)->toHaveCount($copies)
            ->and(is_dir($directory))->toBe($existed || $copies > 0);
    } finally {
        unlink($file);
        array_map(unlink(...), $kept ?? []);

        if (! $existed && is_dir($directory)) {
            rmdir($directory);
        }
    }
})->with([
    'serving pages' => [false, false, 1],
    'serving pages, null turns it off' => [false, true, 0],
    // shieldon:doctor run as root must not leave a directory the web server cannot write.
    'a command' => [true, false, 0],
]);

it('needs a key for the slider CAPTCHA', function () {
    config()->set('app.key', '');

    $this->app->make(CaptchaManager::class)->captcha('slider');
})->throws(RuntimeException::class, 'The slider CAPTCHA needs APP_KEY or shieldon.captcha.drivers.slider.secret.');

it('checks the slider options', function () {
    config()->set('shieldon.captcha.drivers.slider.backgrounds', '/a/picture.png');

    $this->app->make(CaptchaManager::class)->captcha('slider');
})->throws(InvalidConfig::class);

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

it('renders the form before a driver is switched to, so one that cannot render is refused', function () {
    $manager = $this->app->make(CaptchaManager::class);
    $manager->extend('unrenderable', fn () => new class implements CaptchaInterface
    {
        public function form(Visitor $visitor, FormOptions $options): string
        {
            throw new RuntimeException('The CAPTCHA script "x.js" cannot be read.');
        }

        public function verify(Visitor $visitor, array $input): bool
        {
            return false;
        }
    });

    $manager->assertUsable('pow');
    $manager->assertUsable('slider');

    expect(fn () => $manager->assertUsable('unrenderable'))
        ->toThrow(InvalidArgumentException::class, 'The CAPTCHA driver "unrenderable" cannot be used: The CAPTCHA script "x.js" cannot be read.');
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
