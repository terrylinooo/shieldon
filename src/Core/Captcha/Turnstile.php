<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use InvalidArgumentException;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;

/**
 * Cloudflare Turnstile. Works on any site, proxied by Cloudflare or not.
 *
 * The page loads Cloudflare's script, so a Content-Security-Policy must
 * allow https://challenges.cloudflare.com for scripts and frames.
 */
final readonly class Turnstile implements CaptchaInterface
{
    public const FIELD = 'cf-turnstile-response';

    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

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
            '<div class="cf-turnstile" data-sitekey="%s" data-language="%s"></div>'
            .'<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer%s></script>%s',
            Html::escape($this->siteKey),
            Html::escape(strtolower($options->locale)),
            Html::nonce($options->nonce),
            Html::noscript($options),
        );
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        return $this->verification->confirm($visitor, $input) !== null;
    }
}
