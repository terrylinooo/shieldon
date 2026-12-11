<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeHttp;

/**
 * A Google Cloud service account, from its JSON key, signing in with a
 * JWT as Google documents it
 * (https://developers.google.com/identity/protocols/oauth2/service-account#httprest):
 * a JWT with the claims iss (the account's email), scope, aud
 * (TOKEN_URI), iat and exp (at most an hour later), signed RS256 with the
 * key's private key through openssl, is exchanged at TOKEN_URI
 * (grant_type urn:ietf:params:oauth:grant-type:jwt-bearer) for an access
 * token, which is kept and reused until a minute before it expires.
 *
 * It needs PHP's openssl extension. The private key is kept in a Secret. The key file's own token_uri is
 * not followed: the token is always asked of Google's endpoint.
 */
final class GoogleServiceAccount
{
    public const TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public const SCOPE = 'https://www.googleapis.com/auth/cloud-platform';

    /**
     * How long a JWT asks to be valid: Google's maximum.
     */
    public const LIFETIME = 3600;

    public readonly string $clientEmail;

    /**
     * The key's project_id, or null.
     */
    public readonly ?string $projectId;

    private readonly Secret $privateKey;

    private ?AccessToken $token = null;

    /**
     * @param  string  $json  The service account's JSON key, as Google hands it out.
     *
     * @throws InvalidEdgeSetting when it is not a service account key or its private key cannot be read; the message never quotes the key.
     */
    public function __construct(#[SensitiveParameter] string $json, private readonly string $provider = GoogleAddressGroups::PROVIDER)
    {
        $key = json_decode($json, true);
        $email = is_array($key) ? ($key['client_email'] ?? null) : null;
        $pem = is_array($key) ? ($key['private_key'] ?? null) : null;
        $project = is_array($key) ? ($key['project_id'] ?? null) : null;

        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || ! is_string($email) || preg_match('/^[^@\s]+@[^@\s]+\z/', $email) !== 1 || ! is_string($pem)) {
            throw new InvalidEdgeSetting('The Google credentials must be a service account\'s JSON key.', 'google_credentials');
        }

        if (openssl_pkey_get_private($pem) === false) {
            throw new InvalidEdgeSetting('The private key of the Google service account cannot be read.', 'google_credentials');
        }

        $this->clientEmail = $email;
        $this->projectId = is_string($project) && $project !== '' ? $project : null;
        $this->privateKey = new Secret($pem);
    }

    /**
     * An access token for the Google Cloud APIs, signing in when the one
     * kept has expired or is about to.
     *
     * @throws EdgeSyncFailed when Google refuses the key or cannot be reached.
     */
    public function accessToken(EdgeHttp $http, Clock $clock): string
    {
        $now = $clock->now();

        if ($this->token === null || ! $this->token->isFreshAt($now)) {
            $body = http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion($now->getTimestamp()),
            ], '', '&', PHP_QUERY_RFC3986);

            $response = $http->send($this->provider, 'POST', self::TOKEN_URI, ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'], $body);
            $this->token = AccessToken::fromResponse($this->provider, $response, $now);
        }

        return $this->token->value->reveal();
    }

    /**
     * The signed JWT that asks for a token, issued at $issuedAt.
     */
    public function assertion(int $issuedAt): string
    {
        $header = self::base64url(EdgeJson::encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = self::base64url(EdgeJson::encode([
            'iss' => $this->clientEmail,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URI,
            'iat' => $issuedAt,
            'exp' => $issuedAt + self::LIFETIME,
        ]));

        // The key was read when the account was built; a signature that
        // still fails comes out empty, and Google refuses it.
        $signature = '';
        openssl_sign($header.'.'.$claims, $signature, $this->privateKey->reveal(), OPENSSL_ALGO_SHA256);

        return $header.'.'.$claims.'.'.self::base64url($signature);
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
