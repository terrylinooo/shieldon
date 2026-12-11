<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Closure;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;
use stdClass;

/**
 * Entra ID's token endpoint for client credentials and one Azure WAF
 * policy behind Azure Resource Manager, in memory, shaped as the
 * references show them
 * (https://learn.microsoft.com/en-us/entra/identity-platform/v2-oauth2-client-creds-grant-flow,
 * https://learn.microsoft.com/en-us/rest/api/frontdoorservice/webapplicationfirewall/policies/create-or-update,
 * https://learn.microsoft.com/en-us/rest/api/application-gateway/web-application-firewall-policies/create-or-update).
 *
 * A PUT whose If-Match is not the policy's etag is refused with 412. On
 * Front Door with $accepted, a PUT answers 202 and the policy reads as
 * "Updating" $updatingReads times. $beforePut stands for another
 * client's change.
 */
final class FakeAzure implements EdgeHttp
{
    public const TENANT = '72f988bf-86f1-41af-91ab-2d7cd011db47';

    public const CLIENT = '00001111-aaaa-2222-bbbb-3333cccc4444';

    public const SECRET = 'A1bC2dE3fH4iJ5kL6mN7oP8qR9sT0u~secret';

    public const SUBSCRIPTION = '00000000-1111-2222-3333-444444444444';

    public const TOKEN = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.arm-token';

    public stdClass $policy;

    public int $etags = 1;

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    public bool $accepted = false;

    public int $updatingReads = 0;

    public ?Closure $beforePut = null;

    public int $signIns = 0;

    public function __construct(public bool $frontDoor = true)
    {
        $this->policy = $frontDoor ? self::frontDoorPolicy() : self::gatewayPolicy();
        $this->policy->etag = 'W/"1"';
    }

    public function path(): string
    {
        return '/subscriptions/'.self::SUBSCRIPTION.'/resourceGroups/rg-web/providers/Microsoft.Network/'
            .($this->frontDoor ? 'FrontDoorWebApplicationFirewallPolicies/ShieldonPolicy' : 'ApplicationGatewayWebApplicationFirewallPolicies/shieldon-policy');
    }

    /**
     * The custom rules as Azure holds them.
     *
     * @return list<array<string, mixed>>
     */
    public function rules(): array
    {
        $policy = json_decode((string) json_encode($this->policy), true);

        return $this->frontDoor ? $policy['properties']['customRules']['rules'] : $policy['properties']['customRules'];
    }

    /**
     * Shieldon's rules: name => [priority, values].
     *
     * @return array<string, array{int, list<string>}>
     */
    public function ours(): array
    {
        $ours = [];

        foreach ($this->rules() as $rule) {
            if (str_starts_with($rule['name'], 'ShieldonBans')) {
                $condition = $rule['matchConditions'][0];
                $ours[$rule['name']] = [$rule['priority'], $condition[$this->frontDoor ? 'matchValue' : 'matchValues']];
            }
        }

        return $ours;
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     */
    public function setRules(array $rules): void
    {
        $rules = json_decode((string) json_encode($rules));

        if ($this->frontDoor) {
            $this->policy->properties->customRules->rules = $rules;
        } else {
            $this->policy->properties->customRules = $rules;
        }

        $this->policy->etag = 'W/"'.++$this->etags.'"';
    }

    public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        if (str_starts_with($url, 'https://login.microsoftonline.com/')) {
            return $this->token($url, $body);
        }

        if (($headers['Authorization'] ?? '') !== 'Bearer '.self::TOKEN) {
            return self::error(401, 'InvalidAuthenticationToken', 'The access token is invalid.');
        }

        $version = $this->frontDoor ? '2024-02-01' : '2024-05-01';

        if ($url !== 'https://management.azure.com'.$this->path().'?api-version='.$version) {
            return self::error(404, 'ResourceNotFound', 'The Resource was not found.');
        }

        return match ($method) {
            'GET' => $this->get(),
            'PUT' => $this->put($headers, $body),
            default => self::error(405, 'MethodNotAllowed', ''),
        };
    }

    private function token(string $url, string $body): EdgeResponse
    {
        parse_str($body, $form);

        if ($url !== 'https://login.microsoftonline.com/'.self::TENANT.'/oauth2/v2.0/token'
            || $form !== ['client_id' => self::CLIENT, 'client_secret' => self::SECRET, 'scope' => 'https://management.azure.com/.default', 'grant_type' => 'client_credentials']) {
            return new EdgeResponse(401, (string) json_encode([
                'error' => 'invalid_client',
                'error_description' => "AADSTS7000215: Invalid client secret provided.\r\nTrace ID: 0000aaaa",
                'error_codes' => [7000215],
            ]));
        }

        $this->signIns++;

        return new EdgeResponse(200, '{"token_type": "Bearer", "expires_in": 3599, "access_token": "'.self::TOKEN.'"}');
    }

    private function get(): EdgeResponse
    {
        $policy = clone $this->policy;
        $policy->properties = clone $this->policy->properties;

        if ($this->updatingReads > 0) {
            $this->updatingReads--;
            $policy->properties->provisioningState = 'Updating';
        }

        return new EdgeResponse(200, (string) json_encode($policy), ['etag' => (string) $this->policy->etag]);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function put(array $headers, string $body): EdgeResponse
    {
        if ($this->beforePut !== null) {
            ($this->beforePut)($this);
        }

        if (isset($headers['If-Match']) && $headers['If-Match'] !== $this->policy->etag) {
            return self::error(412, 'PreconditionFailed', 'The condition specified using HTTP conditional header(s) is not met.');
        }

        $policy = json_decode($body);
        $policy->etag = 'W/"'.++$this->etags.'"';
        $policy->properties->provisioningState = 'Succeeded';
        $this->policy = $policy;

        if ($this->accepted) {
            $this->updatingReads = max(1, $this->updatingReads);

            return new EdgeResponse(202, (string) json_encode($policy), ['location' => 'https://management.azure.com/operations/1']);
        }

        return new EdgeResponse(200, (string) json_encode($policy));
    }

    public static function error(int $status, string $code, string $message): EdgeResponse
    {
        return new EdgeResponse($status, (string) json_encode(['error' => ['code' => $code, 'message' => $message]]));
    }

    private static function frontDoorPolicy(): stdClass
    {
        return json_decode((string) json_encode([
            'name' => 'ShieldonPolicy',
            'id' => '/subscriptions/'.self::SUBSCRIPTION.'/resourceGroups/rg-web/providers/Microsoft.Network/FrontDoorWebApplicationFirewallPolicies/ShieldonPolicy',
            'type' => 'Microsoft.Network/frontdoorwebapplicationfirewallpolicies',
            'location' => 'Global',
            'tags' => new stdClass,
            'sku' => ['name' => 'Premium_AzureFrontDoor'],
            'properties' => [
                'policySettings' => ['enabledState' => 'Enabled', 'mode' => 'Prevention', 'requestBodyCheck' => 'Enabled'],
                'customRules' => ['rules' => [[
                    'name' => 'AllowOffice',
                    'priority' => 1,
                    'enabledState' => 'Enabled',
                    'ruleType' => 'MatchRule',
                    'matchConditions' => [['matchVariable' => 'SocketAddr', 'selector' => null, 'operator' => 'IPMatch', 'negateCondition' => false, 'matchValue' => ['198.51.100.0/24'], 'transforms' => []]],
                    'action' => 'Allow',
                ]]],
                'managedRules' => ['managedRuleSets' => [['ruleSetType' => 'Microsoft_DefaultRuleSet', 'ruleSetVersion' => '2.1', 'ruleSetAction' => 'Block', 'exclusions' => [], 'ruleGroupOverrides' => []]]],
                'frontendEndpointLinks' => [],
                'securityPolicyLinks' => [],
                'resourceState' => 'Enabled',
                'provisioningState' => 'Succeeded',
            ],
        ]));
    }

    private static function gatewayPolicy(): stdClass
    {
        return json_decode((string) json_encode([
            'name' => 'shieldon-policy',
            'id' => '/subscriptions/'.self::SUBSCRIPTION.'/resourceGroups/rg-web/providers/Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/shieldon-policy',
            'type' => 'Microsoft.Network/applicationgatewaywebapplicationfirewallpolicies',
            'location' => 'westus',
            'properties' => [
                'customRules' => [[
                    'name' => 'Rule1',
                    'priority' => 1,
                    'ruleType' => 'MatchRule',
                    'action' => 'Allow',
                    'state' => 'Enabled',
                    'matchConditions' => [['matchVariables' => [['variableName' => 'RemoteAddr', 'selector' => null]], 'operator' => 'IPMatch', 'negationConditon' => false, 'matchValues' => ['198.51.100.0/24'], 'transforms' => []]],
                ]],
                'policySettings' => ['state' => 'Enabled', 'mode' => 'Prevention', 'requestBodyCheck' => true, 'maxRequestBodySizeInKb' => 128, 'fileUploadLimitInMb' => 100],
                'managedRules' => ['managedRuleSets' => [['ruleSetType' => 'OWASP', 'ruleSetVersion' => '3.2']], 'exclusions' => []],
                'provisioningState' => 'Succeeded',
                'resourceState' => 'Enabled',
            ],
        ]));
    }
}
