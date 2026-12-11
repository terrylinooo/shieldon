<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeHttp;

/**
 * An Entra ID app registration signing in with its client secret, by
 * the OAuth 2.0 client credentials flow
 * (https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow):
 * POST https://login.microsoftonline.com/{tenant}/oauth2/v2.0/token with
 * client_id, client_secret, scope "https://management.azure.com/.default"
 * and grant_type client_credentials. The access token is kept and reused
 * until a minute before it expires; the client secret is kept in a
 * Secret and redacted from every error.
 */
final class AzureClientCredentials
{
    public const LOGIN = 'https://login.microsoftonline.com/';

    public const SCOPE = 'https://management.azure.com/.default';

    private readonly Secret $clientSecret;

    private ?AccessToken $token = null;

    /**
     * @param  string  $tenantId  The directory's id (a GUID) or one of its domains ("contoso.onmicrosoft.com").
     * @param  string  $clientId  The app's application (client) id, a GUID.
     *
     * @throws InvalidEdgeSetting when the tenant, the client id or the secret is malformed; the message never quotes the secret.
     */
    public function __construct(
        public readonly string $tenantId,
        public readonly string $clientId,
        #[SensitiveParameter] string $clientSecret,
        private readonly string $provider = AzureWafPolicy::PROVIDER,
    ) {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]{0,252}\z/', $tenantId) !== 1) {
            throw new InvalidEdgeSetting('The Azure tenant id must be a GUID or a domain name.', 'azure_tenant_id');
        }

        if (preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}\z/', $clientId) !== 1) {
            throw new InvalidEdgeSetting('The Azure client id must be a GUID.', 'azure_client_id');
        }

        if (preg_match('/^[\x21-\x7E]{1,512}\z/', $clientSecret) !== 1) {
            throw new InvalidEdgeSetting('The Azure client secret must be printable ASCII without spaces.', 'azure_client_secret');
        }

        $this->clientSecret = new Secret($clientSecret);
    }

    /**
     * An access token for Azure Resource Manager, signing in when the one
     * kept has expired or is about to.
     *
     * @throws EdgeSyncFailed when Entra ID refuses the credentials or cannot be reached.
     */
    public function accessToken(EdgeHttp $http, Clock $clock): string
    {
        $now = $clock->now();

        if ($this->token === null || ! $this->token->isFreshAt($now)) {
            $body = http_build_query([
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret->reveal(),
                'scope' => self::SCOPE,
                'grant_type' => 'client_credentials',
            ], '', '&', PHP_QUERY_RFC3986);

            $response = $http->send($this->provider, 'POST', self::LOGIN.rawurlencode($this->tenantId).'/oauth2/v2.0/token', [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ], $body);

            $this->token = AccessToken::fromResponse($this->provider, $response, $now, [$this->clientSecret->reveal()]);
        }

        return $this->token->value->reveal();
    }
}
