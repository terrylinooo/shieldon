<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\CaptchaPassed;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;
use Shieldon\Tests\Laravel\Fixtures\FixedVerdict;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    Route::middleware('shieldon')->get('/protected', fn () => 'welcome');

    config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
    config()->set('shieldon.filters.frequency', ['per_second' => 2, 'per_minute' => null, 'per_hour' => null, 'per_day' => null]);
    config()->set('shieldon.captcha.driver', 'fake');
    $this->app->make(CaptchaManager::class)->extend('fake', fn () => new FakeCaptcha);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('lifts the temporary ban of a visitor who passes the challenge, and lets the next request through', function () {
    Event::fake([CaptchaPassed::class]);
    $rules = $this->app->make(RuleRepository::class);

    $this->get('/protected')->assertOk();
    $this->get('/protected')->assertOk();
    $this->get('/protected')
        ->assertForbidden()
        ->assertSee('action="'.route('shieldon.challenge').'"', false)
        ->assertSee('<input type="hidden" name="return" value="/protected">', false);

    expect($rules->find('127.0.0.1')?->type)->toBe(RuleType::TemporaryDeny);

    // Still in the second that tripped the filter.
    $this->post('/shieldon/challenge', ['answer' => 'human', 'return' => '/protected'])
        ->assertStatus(303)
        ->assertHeader('Location', '/protected');

    expect($rules->find('127.0.0.1'))->toBeNull();
    $this->get('/protected')->assertOk()->assertSee('welcome');
    Event::assertDispatched(CaptchaPassed::class, fn (CaptchaPassed $event) => $event->banLifted && $event->visitor->ip === '127.0.0.1');
});

it('tells a visitor who just tripped a filter how long the ban lasts, not the filter window', function () {
    config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 2, 'per_hour' => null, 'per_day' => null]);
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_020));

    $this->get('/protected')->assertOk();
    $this->get('/protected')->assertOk();
    $this->get('/protected')
        ->assertForbidden()
        ->assertHeader('Retry-After', '3600')
        ->assertSee('This ends in about 60 minutes.');

    expect($this->app->make(RuleRepository::class)->find('127.0.0.1')?->expiresAt?->getTimestamp())->toBe(1_700_003_620);

    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_030));
    $this->getJson('/protected')
        ->assertForbidden()
        ->assertHeader('Retry-After', '3590')
        ->assertJsonPath('retry_after', 3590);
});

it('shows the challenge again after a wrong answer and keeps the ban', function () {
    $rules = $this->app->make(RuleRepository::class);
    $rules->save($ban = Rule::temporaryDeny('127.0.0.1', Reason::MinutelyLimit, Carbon::now()->toDateTimeImmutable(), Carbon::now()->addHour()->toDateTimeImmutable()));

    $this->post('/shieldon/challenge', ['answer' => 'bot', 'return' => '/protected?page=2'])
        ->assertUnprocessable()
        ->assertSee('role="alert"', false)
        ->assertSee('<input type="hidden" name="return" value="/protected?page=2">', false);

    expect($rules->find('127.0.0.1'))->toEqual($ban);
    $this->get('/protected')->assertForbidden();
});

it('answers JSON clients of the challenge route', function () {
    $this->postJson('/shieldon/challenge', ['answer' => 'bot'])->assertUnprocessable()->assertExactJson([
        'message' => 'The check failed. Please try again.',
        'action' => 'challenge',
    ]);
    $this->postJson('/shieldon/challenge', ['answer' => 'human', 'return' => '/protected'])
        ->assertOk()
        ->assertExactJson(['passed' => true, 'redirect' => '/protected']);
});

it('sends a permanently banned visitor back to the rejection page', function () {
    $this->app->make(RuleRepository::class)->save(Rule::deny('127.0.0.1', Reason::ManualBan, Carbon::now()->toDateTimeImmutable()));

    $this->post('/shieldon/challenge', ['answer' => 'human', 'return' => '/protected'])->assertStatus(303);
    $this->get('/protected')->assertForbidden()->assertSee('Access denied');
    $this->postJson('/shieldon/challenge', ['answer' => 'human'])->assertForbidden()->assertExactJson([
        'message' => 'Access denied.',
        'action' => 'deny',
    ]);
});

it('only sends visitors back to a path on this site', function (mixed $return) {
    $this->post('/shieldon/challenge', ['answer' => 'human', 'return' => $return])
        ->assertStatus(303)
        ->assertHeader('Location', '/');
})->with([
    'absolute URL' => ['https://evil.example/'],
    'protocol-relative' => ['//evil.example/'],
    'backslash' => ['/\\evil.example/'],
    'scheme' => ['javascript:alert(1)'],
    'header injection' => ["/ok\r\nSet-Cookie: x=1"],
    'missing' => [null],
    'array' => [['/protected']],
]);

it('reaches the challenge route when the firewall runs as global middleware', function () {
    $this->app->make(Kernel::class)->pushMiddleware(FirewallMiddleware::class);
    $this->app->instance(FixedVerdict::class, new FixedVerdict(Verdict::challenge(Reason::MinutelyLimit)));
    config()->set('shieldon.stages', [FixedVerdict::class]);

    $this->get('/protected')->assertForbidden();
    $this->post('/shieldon/challenge', ['answer' => 'human', 'return' => '/protected'])
        ->assertStatus(303)
        ->assertHeader('Location', '/protected');
});

it('passes the image CAPTCHA end to end', function () {
    config()->set('shieldon.captcha.driver', 'image');
    config()->set('shieldon.captcha.drivers.image.alphabet', 'A');
    config()->set('shieldon.captcha.drivers.image.length', 4);

    $this->get('/protected');
    $this->get('/protected');
    $page = $this->get('/protected')->assertForbidden()->assertSee('Type the characters shown in the image');
    preg_match('/name="shieldon_captcha_token" value="([^"]+)"/', $page->getContent(), $token);

    $this->post('/shieldon/challenge', ['shieldon_captcha' => 'aaaa', 'shieldon_captcha_token' => $token[1], 'return' => '/protected'])
        ->assertStatus(303);
    $this->get('/protected')->assertOk();
});

it('passes the proof-of-work CAPTCHA end to end', function () {
    config()->set('shieldon.captcha.driver', 'pow');
    config()->set('shieldon.captcha.drivers.pow.max_number', 1_000);

    $this->get('/protected');
    $this->get('/protected');
    $page = $this->get('/protected')->assertForbidden()
        ->assertSee('data-submit="auto"', false)
        ->assertSee('<p class="shieldon-pow-status" role="status" aria-live="polite">', false)
        ->assertSee('})(document.currentScript.previousElementSibling);', false)
        ->getContent();

    preg_match('/data-salt="([a-f0-9]{32})" data-challenge="([a-f0-9]{64})" data-max="1000"/', $page, $challenge);
    preg_match('/name="shieldon_pow_token" value="([^"]+)"/', $page, $token);
    // The browser's work, done here.
    $answer = (string) collect(range(0, 1_000))->first(fn (int $n) => hash('sha256', $challenge[1].$n) === $challenge[2]);

    $this->post('/shieldon/challenge', ['shieldon_pow' => $answer, 'shieldon_pow_token' => $token[1], 'return' => '/protected'])
        ->assertStatus(303)
        ->assertHeader('Location', '/protected');
    $this->get('/protected')->assertOk()->assertSee('welcome');

    // The token is spent: sent again, it shows a new challenge, which
    // waits for the visitor instead of sending itself, so a check that
    // keeps failing does not loop.
    $this->post('/shieldon/challenge', ['shieldon_pow' => $answer, 'shieldon_pow_token' => $token[1], 'return' => '/protected'])
        ->assertUnprocessable()
        ->assertSee('data-submit="manual"', false)
        ->assertDontSee($token[1], false);
});

it('passes the slider CAPTCHA end to end, with its styles on the page', function () {
    config()->set('shieldon.captcha.driver', 'slider');

    $this->get('/protected');
    $this->get('/protected');
    $page = $this->get('/protected')->assertForbidden()
        ->assertSee('data-submit="auto"', false)
        ->assertSee('<div class="shieldon-slider-handle" role="slider"', false)
        ->assertSee('.shieldon-slider-piece {', false)
        ->getContent();

    preg_match('/name="shieldon_slider_token" value="(([a-f0-9]{32})\.(\d+)\.[^.]+\.([^"]+))"/', $page, $token);
    preg_match('/data-max="(\d+)"/', $page, $max);
    // Where the gap is, found as only the server can: with its key.
    $key = hash_hmac('sha256', 'shieldon-slider-captcha', (string) config('app.key'), true);
    $x = collect(range(0, (int) $max[1]))->first(fn (int $x) => rtrim(strtr(base64_encode(hash_hmac(
        'sha256', implode("\n", ['shieldon-slider-captcha-v1', 'answer', $token[2], $token[3], '127.0.0.1', (string) $x]), $key, true,
    )), '+/', '-_'), '=') === $token[4]);
    $answer = [
        'shieldon_slider' => (string) $x,
        'shieldon_slider_duration' => '1200',
        'shieldon_slider_trail' => 'keyboard',
        'shieldon_slider_token' => $token[1],
        'return' => '/protected',
    ];

    $this->post('/shieldon/challenge', $answer)->assertStatus(303)->assertHeader('Location', '/protected');
    $this->get('/protected')->assertOk()->assertSee('welcome');

    // Spent: a new puzzle, which waits for the button.
    $this->post('/shieldon/challenge', $answer)
        ->assertUnprocessable()
        ->assertSee('data-submit="manual"', false)
        ->assertSee('.shieldon-slider-piece {', false)
        ->assertDontSee($token[1], false);
});

it('locks the slider out for a client after three wrong answers', function () {
    config()->set('shieldon.captcha.driver', 'slider');

    $this->get('/protected');
    $this->get('/protected');
    $page = $this->get('/protected')->getContent();

    for ($i = 0; $i < 3; $i++) {
        preg_match('/name="shieldon_slider_token" value="([^"]+)"/', $page, $token);
        // Wrong whatever the gap: the left end is never a gap.
        $page = $this->post('/shieldon/challenge', [
            'shieldon_slider' => '0', 'shieldon_slider_duration' => '1200', 'shieldon_slider_trail' => 'keyboard',
            'shieldon_slider_token' => $token[1], 'return' => '/protected',
        ])->assertUnprocessable()->getContent();
    }

    expect($page)->toContain('Too many wrong tries. Please wait up to 10 min, then reload the page.')
        ->not->toContain('shieldon_slider_token');
});

it('leaves the slider styles off the pages of other drivers', function () {
    $this->get('/protected');
    $this->get('/protected');
    $this->get('/protected')->assertForbidden()->assertDontSee('shieldon-slider', false);
});

it('throttles the challenge route', function () {
    for ($i = 0; $i < 10; $i++) {
        $this->post('/shieldon/challenge', ['answer' => 'bot'])->assertUnprocessable();
    }

    $this->post('/shieldon/challenge', ['answer' => 'human'])->assertTooManyRequests();
});
