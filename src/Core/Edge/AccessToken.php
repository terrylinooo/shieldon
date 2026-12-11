<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use DateTimeImmutable;
use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;

/**
 * An OAuth 2.0 access token an edge driver got for its API (Google's
 * from a service-account key, Azure's from Entra ID client credentials),
 * kept in a Secret until it expires.
 */
final readonly class AccessToken
{
    /**
     * A token this close to its expiry is fetched again, so a request
     * never goes out with one that expires on the way.
     */
    public const MARGIN = 60;

    public Secret $value;

    public function __construct(#[SensitiveParameter] string $value, public DateTimeImmutable $expiresAt)
    {
        $this->value = new Secret($value);
    }

    /**
     * Whether the token can still be sent at $now.
     */
    public function isFreshAt(DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() < $this->expiresAt->getTimestamp() - self::MARGIN;
    }

    /**
     * The token in a token endpoint's answer (RFC 6749, section 5.1):
     * {"access_token": ..., "expires_in": ..., "token_type": "Bearer"}.
     *
     * @param  list<string>  $secrets  Redacted from the endpoint's error text.
     *
     * @throws EdgeSyncFailed when the endpoint refused the request (section 5.2) or answered without a token.
     */
    public static function fromResponse(string $provider, EdgeResponse $response, DateTimeImmutable $now, #[SensitiveParameter] array $secrets = []): self
    {
        $json = $response->json();

        if (! $response->isSuccessful() || $json === null) {
            $error = is_string($json['error'] ?? null) ? $json['error'] : '';
            $description = is_string($json['error_description'] ?? null) ? $json['error_description'] : '';
            $detail = trim($error.($description === '' ? '' : ': '.$description));

            throw EdgeSyncFailed::signInRefused($provider, $response->status, $detail, $secrets);
        }

        $token = $json['access_token'] ?? null;
        $expiresIn = $json['expires_in'] ?? null;

        // A numeric string is taken too; some token endpoints send one.
        if (is_string($expiresIn) && ctype_digit($expiresIn)) {
            $expiresIn = (int) $expiresIn;
        }

        if (! is_string($token) || preg_match('/^[\x21-\x7E]+\z/', $token) !== 1 || ! is_int($expiresIn) || $expiresIn < 1) {
            throw EdgeSyncFailed::unexpected($provider, 'no access token from the sign-in');
        }

        return new self($token, $now->modify(sprintf('+%d seconds', $expiresIn)));
    }
}
