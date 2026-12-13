<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

const IMAGE_CAPTCHA_SECRET = 'an image captcha secret of 32 b.';

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->counters = new InMemoryCounterStore($this->clock);
    // A one-letter alphabet makes the answer known: AAAA.
    $this->captcha = new ImageCaptcha(IMAGE_CAPTCHA_SECRET, $this->counters, $this->clock, length: 4, ttl: 600, alphabet: 'A');
    $this->visitor = new Visitor('192.0.2.1');
});

function imageToken(string $html): string
{
    preg_match('/name="shieldon_captcha_token" value="([^"]+)"/', $html, $match);

    return $match[1] ?? '';
}

it('renders a labelled image and a signed token', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($html)->toContain('<label for="shieldon-captcha-answer">Type the characters shown in the image</label>')
        ->toContain('id="shieldon-captcha-answer" name="shieldon_captcha" type="text" dir="ltr"')
        ->toContain('alt="Distorted characters to type into the field below"')
        ->toContain('width="200" height="64"')
        ->and(imageToken($html))->toMatch('/^[a-f0-9]{32}\.1728000600\.[\w-]{43}\.[\w-]{43}$/')
        ->and(preg_replace('/src="[^"]*"/', '', $html))->not->toContain('AAAA');

    preg_match('/src="data:image\/png;base64,([^"]+)"/', $html, $match);
    $image = imagecreatefromstring((string) base64_decode($match[1], true));

    expect($image)->toBeInstanceOf(GdImage::class)
        ->and(imagesx($image))->toBe(200)
        ->and(imagesy($image))->toBe(64);
});

it('escapes the translated texts', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions('ja', null, ['image.label' => '<b>"x"</b>', 'image.alt' => 'a&b']));

    expect($html)->toContain('&lt;b&gt;&quot;x&quot;&lt;/b&gt;')
        ->toContain('alt="a&amp;b"');
});

it('accepts the right answer once, in any case and with spaces', function () {
    $token = imageToken($this->captcha->form($this->visitor, new FormOptions));
    $input = ['shieldon_captcha' => ' aa AA ', 'shieldon_captcha_token' => $token];

    expect($this->captcha->verify($this->visitor, $input))->toBeTrue()
        ->and($this->captcha->verify($this->visitor, $input))->toBeFalse();
});

it('spends the token on a wrong answer', function () {
    $token = imageToken($this->captcha->form($this->visitor, new FormOptions));

    expect($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAB', 'shieldon_captcha_token' => $token]))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $token]))->toBeFalse();
});

it('refuses a token issued to another IP address without spending it', function () {
    $token = imageToken($this->captcha->form($this->visitor, new FormOptions));
    $input = ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $token];

    expect($this->captcha->verify(new Visitor('192.0.2.2'), $input))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, $input))->toBeTrue();
});

it('refuses an expired token', function () {
    $token = imageToken($this->captcha->form($this->visitor, new FormOptions));
    $this->clock->advance(600);

    expect($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $token]))->toBeFalse();
});

it('allows a few seconds of clock skew between servers, no more', function (int $ahead, bool $passes) {
    // Issued by a server whose clock runs ahead of this one.
    $other = new ImageCaptcha(IMAGE_CAPTCHA_SECRET, $this->counters, new FrozenClock(1_728_000_000 + $ahead), length: 4, ttl: 600, alphabet: 'A');
    $token = imageToken($other->form($this->visitor, new FormOptions));

    expect($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $token]))->toBe($passes);
})->with([
    'the most skew allowed' => [ImageCaptcha::CLOCK_SKEW, true],
    'one second more' => [ImageCaptcha::CLOCK_SKEW + 1, false],
]);

it('refuses a token signed with another secret or tampered with', function () {
    $other = new ImageCaptcha(str_repeat('x', 32), $this->counters, $this->clock, length: 4, alphabet: 'A');
    $forged = imageToken($other->form($this->visitor, new FormOptions));
    $token = imageToken($this->captcha->form($this->visitor, new FormOptions));
    [$nonce, $expires, $tokenMac, $answerMac] = explode('.', $token);
    $extended = implode('.', [$nonce, (string) ((int) $expires + 60), $tokenMac, $answerMac]);

    expect($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $forged]))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, ['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => $extended]))->toBeFalse()
        ->and($this->counters->get('shieldon:captcha:'.$nonce))->toBe(0);
});

it('refuses missing or malformed fields', function (array $input) {
    expect($this->captcha->verify($this->visitor, $input))->toBeFalse();
})->with([
    'nothing' => [[]],
    'no token' => [['shieldon_captcha' => 'AAAA']],
    'no answer' => [['shieldon_captcha_token' => str_repeat('a', 32).'.1728000600.'.str_repeat('a', 43).'.'.str_repeat('a', 43)]],
    'array answer' => [['shieldon_captcha' => ['AAAA'], 'shieldon_captcha_token' => 'x']],
    'malformed token' => [['shieldon_captcha' => 'AAAA', 'shieldon_captcha_token' => 'not a token']],
]);

it('draws from the whole alphabet', function () {
    $captcha = new ImageCaptcha(IMAGE_CAPTCHA_SECRET, $this->counters, $this->clock);
    $html = $captcha->form($this->visitor, new FormOptions);

    expect($html)->toContain('maxlength="12"')
        ->and($captcha->verify($this->visitor, ['shieldon_captcha' => 'ABCDEF', 'shieldon_captcha_token' => imageToken($html)]))->toBeFalse();
});

it('rejects unsafe options', function (array $options) {
    new ImageCaptcha(...['secret' => IMAGE_CAPTCHA_SECRET, 'counters' => $this->counters, 'clock' => $this->clock, ...$options]);
})->with([
    'short secret' => [['secret' => 'too short']],
    'short code' => [['length' => 3]],
    'long code' => [['length' => 13]],
    'no lifetime' => [['ttl' => 0]],
    'too narrow' => [['width' => 79]],
    'too high' => [['height' => 201]],
    'lower-case alphabet' => [['alphabet' => 'abc']],
    'empty alphabet' => [['alphabet' => '']],
])->throws(InvalidArgumentException::class);
