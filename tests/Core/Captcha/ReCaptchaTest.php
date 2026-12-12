<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ReCaptcha;
use Shieldon\Core\Captcha\ReCaptchaV3;
use Shieldon\Core\Captcha\Turnstile;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Tests\Core\Fakes\FakeFormPoster;

beforeEach(function () {
    $this->poster = new FakeFormPoster;
    $this->visitor = new Visitor('2001:DB8::1');
});

it('renders the reCAPTCHA v2 widget in the visitor language', function () {
    $html = (new ReCaptcha($this->poster, 'site"key', 'secret'))->form($this->visitor, new FormOptions('zh_TW', 'n0nce'));

    expect($html)->toContain('<div class="g-recaptcha" data-sitekey="site&quot;key"></div>')
        ->toContain('src="https://www.google.com/recaptcha/api.js?hl=zh-TW" async defer nonce="n0nce"')
        ->toContain('<noscript>');
});

it('renders the reCAPTCHA v3 token script with safe literals', function () {
    $html = (new ReCaptchaV3($this->poster, '</script>', 'secret', action: 'login/check'))->form($this->visitor, new FormOptions('ja'));

    expect($html)->toContain('name="g-recaptcha-response"')
        ->toContain('api.js?render=%3C%2Fscript%3E&amp;hl=ja"')
        ->toContain('grecaptcha.execute("\\u003C\\/script\\u003E", { action: "login\\/check" })')
        ->toContain("typeof grecaptcha === 'undefined'")
        ->not->toContain('nonce=');
});

it('waits for the visitor on every page, so a failed try cannot loop', function () {
    // The reCAPTCHA v3 script only asks Google for a token when the
    // visitor sends the form; it never sends the form by itself, so the
    // page after a failed try (retry) needs nothing different.
    $captcha = new ReCaptchaV3($this->poster, 'key', 'secret');
    $html = $captcha->form($this->visitor, new FormOptions('en'));

    expect($captcha->form($this->visitor, new FormOptions('en', retry: true)))->toBe($html)
        ->and(substr_count($html, 'form.submit()'))->toBe(1)
        ->and(strpos($html, "form.addEventListener('submit'"))->toBeLessThan(strpos($html, 'form.submit()'));
});

it('renders the Turnstile widget', function () {
    $html = (new Turnstile($this->poster, 'key', 'secret'))->form($this->visitor, new FormOptions('zh-TW', 'abc'));

    expect($html)->toContain('<div class="cf-turnstile" data-sitekey="key" data-language="zh-tw"></div>')
        ->toContain('src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer nonce="abc"');
});

it('falls back to English for a malformed locale', function () {
    expect((new FormOptions('"><script>'))->locale)->toBe('en')
        ->and((new FormOptions('zh_Hant_TW'))->locale)->toBe('zh-Hant-TW');
});

it('verifies the token with the provider', function (string $class, string $field, string $url) {
    $captcha = new $class($this->poster, 'key', 'secret');

    expect($captcha->verify($this->visitor, [$field => 'token']))->toBeTrue()
        ->and($this->poster->posts)->toBe([[$url, ['secret' => 'secret', 'response' => 'token', 'remoteip' => '2001:db8::1']]]);
})->with([
    'reCAPTCHA v2' => [ReCaptcha::class, 'g-recaptcha-response', 'https://www.google.com/recaptcha/api/siteverify'],
    'Turnstile' => [Turnstile::class, 'cf-turnstile-response', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'],
]);

it('fails when the provider refuses the token or cannot be reached', function (?array $reply) {
    $this->poster->reply = $reply;

    expect((new ReCaptcha($this->poster, 'key', 'secret'))->verify($this->visitor, ['g-recaptcha-response' => 'token']))->toBeFalse()
        ->and((new Turnstile($this->poster, 'key', 'secret'))->verify($this->visitor, ['cf-turnstile-response' => 'token']))->toBeFalse();
})->with([
    'refused' => [['success' => false, 'error-codes' => ['invalid-input-response']]],
    'truthy but not true' => [['success' => 'true']],
    'unreachable' => [null],
]);

it('fails without asking the provider when the token is missing or oversized', function (mixed $token) {
    $captcha = new ReCaptcha($this->poster, 'key', 'secret');

    expect($captcha->verify($this->visitor, ['g-recaptcha-response' => $token]))->toBeFalse()
        ->and($this->poster->posts)->toBe([]);
})->with([
    'empty' => [''],
    'array' => [['token']],
    'oversized' => [str_repeat('a', 4097)],
    'missing' => [null],
]);

it('passes a reCAPTCHA v3 token only with the action and a high enough score', function (array $reply, bool $passes) {
    $this->poster->reply = $reply;
    $captcha = new ReCaptchaV3($this->poster, 'key', 'secret', minScore: 0.5);

    expect($captcha->verify($this->visitor, ['g-recaptcha-response' => 'token']))->toBe($passes);
})->with([
    'person' => [['success' => true, 'score' => 0.9, 'action' => 'shieldon_challenge'], true],
    'at the threshold' => [['success' => true, 'score' => 0.5, 'action' => 'shieldon_challenge'], true],
    'whole score' => [['success' => true, 'score' => 1, 'action' => 'shieldon_challenge'], true],
    'bot' => [['success' => true, 'score' => 0.1, 'action' => 'shieldon_challenge'], false],
    'other action' => [['success' => true, 'score' => 0.9, 'action' => 'login'], false],
    'no score' => [['success' => true, 'action' => 'shieldon_challenge'], false],
    'text score' => [['success' => true, 'score' => '0.9', 'action' => 'shieldon_challenge'], false],
    'refused' => [['success' => false, 'score' => 0.9, 'action' => 'shieldon_challenge'], false],
]);

it('rejects empty keys and bad reCAPTCHA v3 options', function (Closure $make) {
    $make($this->poster);
})->with([
    'v2 site key' => [fn ($poster) => new ReCaptcha($poster, ' ', 'secret')],
    'v2 secret' => [fn ($poster) => new ReCaptcha($poster, 'key', '')],
    'Turnstile site key' => [fn ($poster) => new Turnstile($poster, '', 'secret')],
    'Turnstile secret' => [fn ($poster) => new Turnstile($poster, 'key', ' ')],
    'v3 score' => [fn ($poster) => new ReCaptchaV3($poster, 'key', 'secret', minScore: 1.5)],
    'v3 action' => [fn ($poster) => new ReCaptchaV3($poster, 'key', 'secret', action: 'a-b')],
])->throws(InvalidArgumentException::class);
