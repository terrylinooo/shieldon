<?php

declare(strict_types=1);

use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ProofOfWorkCaptcha;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

const POW_CAPTCHA_SECRET = 'a proof-of-work secret of 32 b..';

/** The form the browser script is tested against; see resources/panel/test/proof-of-work.test.ts. */
const POW_FIXTURE = __DIR__.'/../../../resources/panel/test/fixtures/proof-of-work-form.html';

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->counters = new InMemoryCounterStore($this->clock);
    // The lowest difficulty keeps the search in these tests short.
    $this->captcha = new ProofOfWorkCaptcha(POW_CAPTCHA_SECRET, $this->counters, $this->clock, maxNumber: 1_000, ttl: 300);
    $this->visitor = new Visitor('192.0.2.1');
});

/**
 * The challenge's public values, read from the form as the browser does.
 *
 * @return array{salt: string, challenge: string, max: int, token: string}
 */
function powChallenge(string $html): array
{
    preg_match('/data-salt="([^"]*)" data-challenge="([^"]*)" data-max="([^"]*)"/', $html, $data);
    preg_match('/name="shieldon_pow_token" value="([^"]*)"/', $html, $token);

    return ['salt' => $data[1] ?? '', 'challenge' => $data[2] ?? '', 'max' => (int) ($data[3] ?? 0), 'token' => $token[1] ?? ''];
}

/**
 * Do the browser's work: the number whose hash is the challenge.
 */
function powSolve(string $html): string
{
    ['salt' => $salt, 'challenge' => $challenge, 'max' => $max] = powChallenge($html);

    for ($n = 0; $n <= $max; $n++) {
        if (hash('sha256', $salt.$n) === $challenge) {
            return (string) $n;
        }
    }

    throw new LogicException('The challenge has no solution.');
}

/**
 * @return array{shieldon_pow: string, shieldon_pow_token: string}
 */
function powInput(string $html, ?string $answer = null): array
{
    return ['shieldon_pow' => $answer ?? powSolve($html), 'shieldon_pow_token' => powChallenge($html)['token']];
}

/**
 * The token with one of its five parts replaced.
 */
function powTamper(string $token, int $part, string $value): string
{
    $parts = explode('.', $token);
    $parts[$part] = $value;

    return implode('.', $parts);
}

it('renders the challenge, a status line, the fields, the script and a fallback', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $challenge = powChallenge($html);

    expect($html)->toStartWith('<div class="shieldon-pow-captcha" data-salt="')
        ->toContain('data-max="1000" data-submit="auto" data-working="Checking your browser…" data-done="Done. Continuing…"')
        ->toContain('data-ready="Done. Press the button to continue."')
        ->toContain('data-failed="Your browser could not finish the check. Send the form to try a new one."')
        // Until the script replaces it, the status says a script should
        // run here and what to do when it does not: no <noscript> besides.
        ->toContain('<p class="shieldon-pow-status" role="status" aria-live="polite">This check runs a script in your browser. If this message stays, JavaScript is off or blocked: turn it on and reload the page, or, if it is on, the site&apos;s security settings are blocking the check; please contact the site.</p>')
        ->toContain('<input type="hidden" name="shieldon_pow" value="">')
        ->toContain('</div><script>(function (shieldonElement) {')
        ->toContain('function challengeForm(container, go)')
        ->toContain('function solve(salt, challenge, max)')
        ->toEndWith("})(document.currentScript.previousElementSibling);\n</script>")
        ->not->toContain('<noscript>')
        ->and($challenge['salt'])->toMatch('/^[a-f0-9]{32}$/')
        ->and($challenge['challenge'])->toMatch('/^[a-f0-9]{64}$/')
        ->and($challenge['max'])->toBe(1_000)
        ->and($challenge['token'])->toMatch('/^'.$challenge['salt'].'\.1728000300\.1000\.'.$challenge['challenge'].'\.[\w-]{43}$/');
});

it('waits for the visitor after a failed try', function () {
    expect($this->captcha->form($this->visitor, new FormOptions(retry: true)))->toContain('data-max="1000" data-submit="manual"');
});

it('draws a new salt and number for every form', function () {
    $first = powChallenge($this->captcha->form($this->visitor, new FormOptions));
    $second = powChallenge($this->captcha->form($this->visitor, new FormOptions));

    expect($second['salt'])->not->toBe($first['salt'])
        ->and($second['challenge'])->not->toBe($first['challenge']);
});

it('adds the CSP nonce to the script and escapes the translated texts', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions('ja', '"n0nce"', [
        'pow.blocked' => '<script>',
        'pow.working' => '<b>確認中</b>',
        'pow.done' => 'a&b',
        'pow.ready' => "it's",
        'pow.failed' => '"failed"',
    ]));

    expect($html)->toContain('<script nonce="&quot;n0nce&quot;">(function (shieldonElement) {')
        ->toContain('data-working="&lt;b&gt;確認中&lt;/b&gt;" data-done="a&amp;b" data-ready="it&apos;s" data-failed="&quot;failed&quot;"')
        ->toContain('aria-live="polite">&lt;script&gt;</p>');
});

it('renders what the browser script is tested against', function () {
    // The fixture is a form rendered by this class, with the script left
    // out. Comparing the markup around the random values keeps it, and so
    // the script's tests, in step with form().
    $shape = fn (string $html) => preg_replace(
        ['/<script>.*<\/script>/s', '/"[a-f0-9]{32}"/', '/"[a-f0-9]{64}"/', '/value="[a-f0-9]{32}\.[^"]+"/'],
        ['<script></script>', '"SALT"', '"CHALLENGE"', 'value="TOKEN"'],
        $html,
    );

    $fixture = trim((string) file_get_contents(POW_FIXTURE));

    expect($shape($fixture))->toBe($shape($this->captcha->form($this->visitor, new FormOptions)))
        // The script's tests find 301 for it, and this driver takes 301.
        ->and(powSolve($fixture))->toBe('301')
        ->and($this->captcha->verify($this->visitor, powInput($fixture, '301')))->toBeTrue();
});

it('accepts the number that hashes to the challenge, once', function () {
    $input = powInput($this->captcha->form($this->visitor, new FormOptions));

    expect($this->captcha->verify($this->visitor, $input))->toBeTrue()
        ->and($this->captcha->verify($this->visitor, $input))->toBeFalse();
});

it('accepts a solution at either end of the range', function (int $n) {
    // A form whose secret number is known: the challenge is rebuilt and
    // re-signed the way form() does it.
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $salt = powChallenge($html)['salt'];
    $challenge = hash('sha256', $salt.$n);
    $mac = (fn (string ...$values) => $this->mac(...$values))->call($this->captcha, $salt, '1728000300', '1000', $challenge, '192.0.2.1');
    $token = implode('.', [$salt, '1728000300', '1000', $challenge, $mac]);

    expect($this->captcha->verify($this->visitor, ['shieldon_pow' => (string) $n, 'shieldon_pow_token' => $token]))->toBeTrue();
})->with([0, 1_000]);

it('spends the token on a wrong number', function () {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $wrong = (string) (((int) powSolve($html) + 1) % 1_001);

    expect($this->captcha->verify($this->visitor, powInput($html, $wrong)))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, powInput($html)))->toBeFalse();
});

it('refuses a number above the maximum even when it hashes right', function () {
    // Found by searching past the maximum: a token whose challenge is the
    // hash of 1001 is refused although the hash matches.
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $salt = powChallenge($html)['salt'];
    $challenge = hash('sha256', $salt.'1001');
    $mac = (fn (string ...$values) => $this->mac(...$values))->call($this->captcha, $salt, '1728000300', '1000', $challenge, '192.0.2.1');

    expect($this->captcha->verify($this->visitor, [
        'shieldon_pow' => '1001',
        'shieldon_pow_token' => implode('.', [$salt, '1728000300', '1000', $challenge, $mac]),
    ]))->toBeFalse();
});

it('refuses a token issued to another IP address without spending it', function () {
    $input = powInput($this->captcha->form($this->visitor, new FormOptions));

    expect($this->captcha->verify(new Visitor('192.0.2.2'), $input))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, $input))->toBeTrue();
});

it('refuses an expired token', function () {
    $input = powInput($this->captcha->form($this->visitor, new FormOptions));
    $this->clock->advance(300);

    expect($this->captcha->verify($this->visitor, $input))->toBeFalse();
});

it('accepts a token until its last second', function () {
    $input = powInput($this->captcha->form($this->visitor, new FormOptions));
    $this->clock->advance(299);

    expect($this->captcha->verify($this->visitor, $input))->toBeTrue();
});

it('allows a few seconds of clock skew between servers, no more', function (int $ahead, bool $passes) {
    // Issued by a server whose clock runs ahead of this one.
    $other = new ProofOfWorkCaptcha(POW_CAPTCHA_SECRET, $this->counters, new FrozenClock(1_728_000_000 + $ahead), maxNumber: 1_000, ttl: 300);

    expect($this->captcha->verify($this->visitor, powInput($other->form($this->visitor, new FormOptions))))->toBe($passes);
})->with([
    'in step' => [0, true],
    'the most skew allowed' => [ProofOfWorkCaptcha::CLOCK_SKEW, true],
    'one second more' => [ProofOfWorkCaptcha::CLOCK_SKEW + 1, false],
]);

it('refuses a token that expires later than the lifetime allows', function () {
    // A secret shared with a driver configured with a longer lifetime
    // signs tokens this one must not honour.
    $longer = new ProofOfWorkCaptcha(POW_CAPTCHA_SECRET, $this->counters, $this->clock, maxNumber: 1_000, ttl: 3_600);
    $input = powInput($longer->form($this->visitor, new FormOptions));

    expect($this->captcha->verify($this->visitor, $input))->toBeFalse()
        ->and($longer->verify($this->visitor, $input))->toBeTrue();
});

it('refuses a token signed with another secret or tampered with, without spending it', function (int $part, Closure $value) {
    $html = $this->captcha->form($this->visitor, new FormOptions);
    $input = powInput($html);
    $token = $input['shieldon_pow_token'];
    $tampered = powTamper($token, $part, $value(explode('.', $token)[$part]));

    expect($tampered)->not->toBe($token)
        ->and($this->captcha->verify($this->visitor, ['shieldon_pow_token' => $tampered] + $input))->toBeFalse()
        ->and($this->counters->get('shieldon:captcha:pow:'.powChallenge($html)['salt']))->toBe(0)
        ->and($this->captcha->verify($this->visitor, $input))->toBeTrue();
})->with([
    'another salt' => [0, fn () => str_repeat('a', 32)],
    'a later expiry' => [1, fn (string $expires) => (string) ((int) $expires + 60)],
    'another maximum' => [2, fn () => '999'],
    'an easier challenge' => [3, fn () => hash('sha256', 'a known input')],
    'another MAC' => [4, fn () => str_repeat('A', 43)],
]);

it('refuses a token from a driver with another secret', function () {
    $other = new ProofOfWorkCaptcha(str_repeat('x', 32), $this->counters, $this->clock, maxNumber: 1_000);
    $html = $other->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, powInput($html)))->toBeFalse()
        ->and($this->counters->get('shieldon:captcha:pow:'.powChallenge($html)['salt']))->toBe(0);
});

it('refuses missing, malformed or oversized fields without spending the token', function (Closure $input) {
    $html = $this->captcha->form($this->visitor, new FormOptions);

    expect($this->captcha->verify($this->visitor, $input(powInput($html))))->toBeFalse()
        ->and($this->captcha->verify($this->visitor, powInput($html)))->toBeTrue();
})->with([
    'nothing' => [fn () => []],
    'no token' => [fn (array $input) => ['shieldon_pow' => $input['shieldon_pow']]],
    'no answer' => [fn (array $input) => ['shieldon_pow_token' => $input['shieldon_pow_token']]],
    'array answer' => [fn (array $input) => ['shieldon_pow' => [$input['shieldon_pow']]] + $input],
    'array token' => [fn (array $input) => ['shieldon_pow_token' => [$input['shieldon_pow_token']]] + $input],
    'empty answer' => [fn (array $input) => ['shieldon_pow' => ''] + $input],
    'negative answer' => [fn (array $input) => ['shieldon_pow' => '-1'] + $input],
    'leading zero' => [fn (array $input) => ['shieldon_pow' => '0'.$input['shieldon_pow']] + $input],
    'spaces' => [fn (array $input) => ['shieldon_pow' => ' '.$input['shieldon_pow']] + $input],
    'trailing newline' => [fn (array $input) => ['shieldon_pow' => $input['shieldon_pow']."\n"] + $input],
    'decimal' => [fn (array $input) => ['shieldon_pow' => $input['shieldon_pow'].'.0'] + $input],
    'oversized answer' => [fn (array $input) => ['shieldon_pow' => str_repeat('9', 100_000)] + $input],
    'malformed token' => [fn (array $input) => ['shieldon_pow_token' => 'not a token'] + $input],
    'token with a newline' => [fn (array $input) => ['shieldon_pow_token' => $input['shieldon_pow_token']."\n"] + $input],
    'oversized token' => [fn (array $input) => ['shieldon_pow_token' => $input['shieldon_pow_token'].str_repeat('a', 100_000)] + $input],
    'upper-case challenge' => [fn (array $input) => ['shieldon_pow_token' => powTamper($input['shieldon_pow_token'], 3, strtoupper(explode('.', $input['shieldon_pow_token'])[3]))] + $input],
]);

it('uses the default difficulty when none is given', function () {
    $captcha = new ProofOfWorkCaptcha(POW_CAPTCHA_SECRET, $this->counters, $this->clock);

    expect(powChallenge($captcha->form($this->visitor, new FormOptions))['max'])->toBe(ProofOfWorkCaptcha::DEFAULT_MAX_NUMBER)
        ->and(ProofOfWorkCaptcha::DEFAULT_MAX_NUMBER)->toBe(250_000);
});

it('accepts the extreme difficulties', function (int $max) {
    $captcha = new ProofOfWorkCaptcha(POW_CAPTCHA_SECRET, $this->counters, $this->clock, maxNumber: $max);

    expect(powChallenge($captcha->form($this->visitor, new FormOptions))['max'])->toBe($max);
})->with([ProofOfWorkCaptcha::MIN_MAX_NUMBER, ProofOfWorkCaptcha::MAX_MAX_NUMBER]);

it('rejects unsafe options', function (array $options, string $message) {
    expect(fn () => new ProofOfWorkCaptcha(...['secret' => POW_CAPTCHA_SECRET, 'counters' => $this->counters, 'clock' => $this->clock, ...$options]))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'short secret' => [['secret' => str_repeat('s', 15)], 'The proof-of-work CAPTCHA secret must be at least 16 bytes long.'],
    'too easy' => [['maxNumber' => 999], 'The proof-of-work CAPTCHA difficulty must be between 1000 and 10000000, 999 given.'],
    'too hard' => [['maxNumber' => 10_000_001], 'The proof-of-work CAPTCHA difficulty must be between 1000 and 10000000, 10000001 given.'],
    'no lifetime' => [['ttl' => 0], 'The proof-of-work CAPTCHA lifetime must be at least one second, 0 given.'],
]);
