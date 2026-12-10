<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use InvalidArgumentException;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;

/**
 * Google reCAPTCHA v3: no puzzle, Google scores the visitor from 0.0 (a
 * bot) to 1.0 (a person) when they submit the form.
 *
 * A token passes when Google confirms it, it was made for $action and its
 * score is at least $minScore. A visitor scored below the threshold has no
 * puzzle to fall back on and stays challenged; prefer reCAPTCHA v2 or
 * Turnstile when that matters. The Content-Security-Policy needs the same
 * sources as reCAPTCHA v2, and the page's nonce for the inline script.
 */
final readonly class ReCaptchaV3 implements CaptchaInterface
{
    private SiteVerification $verification;

    /**
     * @throws InvalidArgumentException when a key is empty, the score is
     *                                  outside 0 to 1 or the action is not made of letters, digits, "_" and "/".
     */
    public function __construct(
        FormPoster $poster,
        private string $siteKey,
        string $secretKey,
        private float $minScore = 0.5,
        private string $action = 'shieldon_challenge',
    ) {
        SiteVerification::assertSiteKey($siteKey);

        if ($minScore < 0.0 || $minScore > 1.0) {
            throw new InvalidArgumentException(sprintf('The reCAPTCHA v3 score must be between 0 and 1, %s given.', $minScore));
        }

        if (preg_match('#^[A-Za-z0-9_/]{1,100}\z#', $action) !== 1) {
            throw new InvalidArgumentException('The reCAPTCHA v3 action may only contain letters, digits, "_" and "/".');
        }

        $this->verification = new SiteVerification($poster, ReCaptcha::VERIFY_URL, $secretKey, ReCaptcha::FIELD);
    }

    /**
     * A hidden field and a script that fills it with a fresh token when the
     * form is submitted; tokens expire after two minutes, so it is not
     * fetched when the page loads. When Google's script did not load, the
     * form is posted without a token and fails like a wrong answer.
     */
    public function form(Visitor $visitor, FormOptions $options): string
    {
        $nonce = Html::nonce($options->nonce);
        $script = <<<'JS'
            (function () {
                var field = document.getElementById('shieldon-recaptcha-token');
                var form = field.form;
                if (!form) { return; }
                form.addEventListener('submit', function (event) {
                    // Without Google's script (blocked by a CSP or the network)
                    // the form is sent as it is, and the empty token fails
                    // visibly instead of leaving the button dead.
                    if (field.value !== '' || typeof grecaptcha === 'undefined') { return; }
                    event.preventDefault();
                    grecaptcha.ready(function () {
                        grecaptcha.execute(%1$s, { action: %2$s }).then(function (token) {
                            field.value = token;
                            form.submit();
                        });
                    });
                });
            })();
            JS;

        return sprintf(
            '<input type="hidden" id="shieldon-recaptcha-token" name="%s" value="">'
            .'<script src="https://www.google.com/recaptcha/api.js?render=%s&amp;hl=%s"%s></script>'
            .'<script%s>%s</script>%s',
            ReCaptcha::FIELD,
            Html::escape(rawurlencode($this->siteKey)),
            Html::escape(rawurlencode($options->locale)),
            $nonce,
            $nonce,
            sprintf($script, Html::js($this->siteKey), Html::js($this->action)),
            Html::noscript($options),
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        $answer = $this->verification->confirm($visitor, $input);
        $score = $answer['score'] ?? null;

        return $answer !== null
            && ($answer['action'] ?? null) === $this->action
            && (is_float($score) || is_int($score))
            && $score >= $this->minScore;
    }
}
