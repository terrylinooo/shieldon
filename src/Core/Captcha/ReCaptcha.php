<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use InvalidArgumentException;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;

/**
 * Google reCAPTCHA v2, the "I'm not a robot" checkbox.
 *
 * The page loads Google's script, so a Content-Security-Policy must allow
 * https://www.google.com/recaptcha/ and https://www.gstatic.com/recaptcha/.
 */
final readonly class ReCaptcha implements CaptchaInterface
{
    public const FIELD = 'g-recaptcha-response';

    public const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private SiteVerification $verification;

    /**
     * @throws InvalidArgumentException when a key is empty.
     */
    public function __construct(FormPoster $poster, private string $siteKey, string $secretKey)
    {
        SiteVerification::assertSiteKey($siteKey);

        $this->verification = new SiteVerification($poster, self::VERIFY_URL, $secretKey, self::FIELD);
    }

    public function form(Visitor $visitor, FormOptions $options): string
    {
        return sprintf(
            '<div class="g-recaptcha" data-sitekey="%s"></div>'
            .'<script src="https://www.google.com/recaptcha/api.js?hl=%s" async defer%s></script>%s',
            Html::escape($this->siteKey),
            Html::escape(rawurlencode($options->locale)),
            Html::nonce($options->nonce),
            Html::noscript($options),
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        return $this->verification->confirm($visitor, $input) !== null;
    }
}
