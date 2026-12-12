<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Visitor;

/**
 * A proof-of-work check: the visitor's browser runs a script that finds a
 * number, then submits the form on its own. Nothing to type or click, no
 * third party, no cookie, and it works on plain-HTTP pages.
 *
 * What it proves is that the client runs JavaScript; the CPU it burns is
 * not the point. A scripted solver (the same search in native code) pays
 * a few milliseconds per token, and solving lifts the challenge and
 * starts the filters' counts over (ResolveChallenge), so such a client
 * is held back only by the challenge route's throttle; escalation does
 * not catch it either, since it solves at once. Sites that must stop
 * scrapers should tighten the challenge route's throttle or use the
 * image CAPTCHA, Turnstile or reCAPTCHA.
 *
 * The server picks a random salt and a secret number n from 0 to
 * $maxNumber, and publishes challenge = SHA-256(salt . n). The browser
 * tries every number until one hashes to the challenge; the server checks
 * the answer with a single hash. The salt is the token's random nonce.
 *
 * The form carries a signed token instead of server-side state:
 * nonce.expires.max.challenge.mac. One HMAC covers every value before it
 * and the visitor's IP, so no part can be swapped, extended or moved to
 * another address (a second MAC, as the image CAPTCHA has for its hidden
 * answer, would add nothing: nothing here is secret). Forged tokens are
 * refused before the CounterStore is touched. Each token is good for one
 * try: the first answer posted with it spends it, right or wrong, so the
 * server cannot be used to test numbers. The store must be shared by
 * every worker, as for the filters. Checking costs one HMAC and one
 * SHA-256, whatever the visitor sends. A token dated up to CLOCK_SKEW
 * seconds beyond the lifetime passes, for servers whose clocks differ a
 * little.
 *
 * The browser script (scripts/proof-of-work.js) computes SHA-256 in plain
 * JavaScript on every page, not with crypto.subtle, which plain-HTTP
 * pages lack and which measured about three times slower in Chromium for
 * inputs this short. It is inlined with the page's CSP nonce: with a
 * Content-Security-Policy, the page must pass its nonce (FormOptions)
 * or the script is blocked. Until the script runs, the status line says
 * a script should run here and what to do when it does not (JavaScript
 * off, or blocked by the site). After a failed try ($options->retry) it
 * waits for the visitor to press the button instead of sending the form
 * itself.
 */
final readonly class ProofOfWorkCaptcha implements CaptchaInterface
{
    public const ANSWER = 'shieldon_pow';

    public const TOKEN = 'shieldon_pow_token';

    /**
     * The default difficulty. Worst case, every number tried: about 0.3
     * seconds in desktop Chrome (measured), 1 to 1.5 seconds on a
     * mid-range phone and about 3 on an old low-end one (estimated, as
     * phones run JavaScript 3 to 5 and about 10 times slower). The
     * average is half of that.
     */
    public const DEFAULT_MAX_NUMBER = 250_000;

    /** The lowest difficulty accepted. */
    public const MIN_MAX_NUMBER = 1_000;

    /** The highest difficulty accepted: beyond it old phones take minutes. The script has the same limit. */
    public const MAX_MAX_NUMBER = 10_000_000;

    /** Seconds a token may be dated beyond the lifetime, for servers whose clocks differ. */
    public const CLOCK_SKEW = 5;

    private const SCRIPT = __DIR__.'/scripts/proof-of-work.js';

    private const TOKEN_PATTERN = '/^([a-f0-9]{32})\.(\d{1,12})\.(\d{1,8})\.([a-f0-9]{64})\.([A-Za-z0-9_-]{43})\z/';

    /** A whole number without leading zeros, no longer than MAX_MAX_NUMBER. */
    private const ANSWER_PATTERN = '/^(0|[1-9][0-9]{0,7})\z/';

    private string $secret;

    /**
     * @param  string  $secret  At least 16 bytes, kept on the server; the Laravel layer derives it from APP_KEY.
     * @param  int  $maxNumber  The difficulty: the highest number the browser may have to try.
     * @param  int  $ttl  Seconds a visitor's browser has to solve and send it.
     *
     * @throws InvalidArgumentException when an option is out of range.
     */
    public function __construct(
        #[\SensitiveParameter] string $secret,
        private CounterStore $counters,
        private Clock $clock,
        private int $maxNumber = self::DEFAULT_MAX_NUMBER,
        private int $ttl = 300,
    ) {
        if (strlen($secret) < 16) {
            throw new InvalidArgumentException('The proof-of-work CAPTCHA secret must be at least 16 bytes long.');
        }

        if ($maxNumber < self::MIN_MAX_NUMBER || $maxNumber > self::MAX_MAX_NUMBER) {
            throw new InvalidArgumentException(sprintf(
                'The proof-of-work CAPTCHA difficulty must be between %d and %d, %d given.',
                self::MIN_MAX_NUMBER, self::MAX_MAX_NUMBER, $maxNumber,
            ));
        }

        if ($ttl < 1) {
            throw new InvalidArgumentException(sprintf('The proof-of-work CAPTCHA lifetime must be at least one second, %d given.', $ttl));
        }

        $this->secret = $secret;
    }

    /**
     * The challenge's values and texts in data attributes, a status line
     * the script takes over, the answer and token fields and the inlined
     * script. Until the script runs, the status line covers both reasons
     * it may not (JavaScript off, or blocked by the page's CSP), so there
     * is no separate <noscript> message to contradict it.
     */
    public function form(Visitor $visitor, FormOptions $options): string
    {
        $nonce = bin2hex(random_bytes(16));
        $max = (string) $this->maxNumber;
        $challenge = hash('sha256', $nonce.random_int(0, $this->maxNumber));
        $expires = (string) ($this->clock->now()->getTimestamp() + $this->ttl);
        $token = implode('.', [$nonce, $expires, $max, $challenge, $this->mac($nonce, $expires, $max, $challenge, $visitor->ip)]);

        return sprintf(
            '<div class="shieldon-pow-captcha" data-salt="%s" data-challenge="%s" data-max="%s" data-submit="%s"'
            .' data-working="%s" data-done="%s" data-ready="%s" data-failed="%s">'
            .'<p class="shieldon-pow-status" role="status" aria-live="polite">%s</p>'
            .'<input type="hidden" name="%s" value="">'
            .'<input type="hidden" name="%s" value="%s">'
            .'</div>%s',
            $nonce,
            $challenge,
            $max,
            $options->retry ? 'manual' : 'auto',
            Html::escape($options->text('pow.working', 'Checking your browser…')),
            Html::escape($options->text('pow.done', 'Done. Continuing…')),
            Html::escape($options->text('pow.ready', 'Done. Press the button to continue.')),
            Html::escape($options->text('pow.failed', 'Your browser could not finish the check. Send the form to try a new one.')),
            Html::escape($options->text('pow.blocked', "This check runs a script in your browser. If this message stays, JavaScript is off or blocked: turn it on and reload the page, or, if it is on, the site's security settings are blocking the check; please contact the site.")),
            self::ANSWER,
            self::TOKEN,
            $token,
            Html::script(self::SCRIPT, $options->nonce),
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        $answer = $input[self::ANSWER] ?? null;
        $token = $input[self::TOKEN] ?? null;

        if (! is_string($answer) || ! is_string($token)
            || preg_match(self::ANSWER_PATTERN, $answer) !== 1
            || preg_match(self::TOKEN_PATTERN, $token, $parts) !== 1) {
            return false;
        }

        [, $nonce, $expires, $max, $challenge, $mac] = $parts;
        $left = (int) $expires - $this->clock->now()->getTimestamp();

        if ($left <= 0 || $left > $this->ttl + self::CLOCK_SKEW || ! hash_equals($this->mac($nonce, $expires, $max, $challenge, $visitor->ip), $mac)) {
            return false;
        }

        // Spend the token before comparing, so each costs a full search
        // and the server cannot be asked whether a number is right.
        if ($this->counters->increment('shieldon:captcha:pow:'.$nonce, $left) !== 1) {
            return false;
        }

        return (int) $answer <= (int) $max && hash_equals($challenge, hash('sha256', $nonce.$answer));
    }

    private function mac(string ...$values): string
    {
        $mac = hash_hmac('sha256', implode("\n", ['shieldon-pow-captcha-v1', ...$values]), $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
