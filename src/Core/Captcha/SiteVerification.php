<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use InvalidArgumentException;
use Shieldon\Core\Contracts\FormPoster;
use Shieldon\Core\Inspection\Visitor;

/**
 * The server-side check that reCAPTCHA and Turnstile share: post the
 * token from the form, with the secret key and the visitor's IP, to the
 * provider's siteverify endpoint.
 *
 * @internal
 */
final readonly class SiteVerification
{
    /**
     * Tokens are a few hundred to about two thousand characters; anything
     * longer is not sent to the provider.
     */
    private const MAX_TOKEN_LENGTH = 4096;

    /**
     * @throws InvalidArgumentException when the secret key is empty.
     */
    public function __construct(
        private FormPoster $poster,
        private string $url,
        private string $secret,
        private string $field,
    ) {
        if (trim($secret) === '') {
            throw new InvalidArgumentException('The CAPTCHA secret key must not be empty.');
        }
    }

    /**
     * The provider's answer when it confirms the token, otherwise null.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>|null
     */
    public function confirm(Visitor $visitor, array $input): ?array
    {
        $token = $input[$this->field] ?? null;

        if (! is_string($token) || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return null;
        }

        $answer = $this->poster->post($this->url, [
            'secret' => $this->secret,
            'response' => $token,
            'remoteip' => $visitor->ip,
        ]);

        return ($answer['success'] ?? false) === true ? $answer : null;
    }

    /**
     * @throws InvalidArgumentException when the site key is empty.
     */
    public static function assertSiteKey(string $siteKey): void
    {
        if (trim($siteKey) === '') {
            throw new InvalidArgumentException('The CAPTCHA site key must not be empty.');
        }
    }
}
