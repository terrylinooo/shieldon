<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use InvalidArgumentException;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Enums\AzureMatchVariable;
use Shieldon\Core\Enums\AzureWafPolicyType;
use Shieldon\Core\Enums\IpFamily;
use stdClass;

/**
 * Custom rules of an Azure WAF policy, on Front Door or on Application
 * Gateway, that block the banned addresses with an IPMatch condition,
 * through Azure Resource Manager:
 *
 * - Front Door: Microsoft.Network/FrontDoorWebApplicationFirewallPolicies
 *   (https://learn.microsoft.com/en-us/rest/api/frontdoorservice/webapplicationfirewall/policies/create-or-update),
 *   whose PUT may answer 202 and finish later.
 * - Application Gateway: Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies
 *   (https://learn.microsoft.com/en-us/rest/api/application-gateway/web-application-firewall-policies/create-or-update).
 *
 * A policy is read and written whole. The driver owns the custom rules
 * named "{rulePrefix}1", "{rulePrefix}2", ... with the priorities from
 * $firstPriority up, and leaves every other rule and setting as it reads
 * them. One rule holds at most $valuesPerRule ranges, so the entries are
 * split across as many rules as they need, up to $maxRules.
 *
 * Limits (https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits):
 * 100 custom rules per policy on both; 600 IP ranges per custom rule on
 * Front Door; 540 IP ranges per match condition on Application Gateway,
 * 600 with CRS 3.2 or DRS. Priorities are unique in a policy, from 1 to
 * 100 on Application Gateway, whose IPMatch takes IPv4 only
 * (https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview).
 *
 * apply() reads the policy again, applies the batch to the rules as they
 * are then, and writes it with the etag it read, in the body and in
 * If-Match. The two references document the etag but no If-Match
 * parameter; when Azure refuses a write as a conflict (HTTP 409 or 412)
 * the driver reads and tries again, up to MAX_ATTEMPTS, and when it does
 * not check, the last write wins and the next run converges.
 *
 * Signs in with an Entra ID app's client secret (AzureClientCredentials);
 * the app needs read and write on the one policy (see docs/3.x/edge-firewalls.md).
 */
final readonly class AzureWafPolicy implements EdgeBlocklist
{
    public const PROVIDER = 'Azure WAF';

    public const ARM = 'https://management.azure.com';

    public const FRONT_DOOR_API = '2024-02-01';

    public const APPLICATION_GATEWAY_API = '2024-05-01';

    /**
     * Custom rules a policy holds at most.
     */
    public const MAX_RULES = 100;

    /**
     * IP ranges one rule holds at most (Front Door; Application Gateway
     * with CRS 3.2 or DRS).
     */
    public const MAX_VALUES = 600;

    /**
     * IP ranges one Application Gateway match condition holds with CRS
     * 3.1 or older, the default there.
     */
    public const APPLICATION_GATEWAY_VALUES = 540;

    /**
     * Writes of one batch, the first included.
     */
    public const MAX_ATTEMPTS = 3;

    public int $valuesPerRule;

    /** @var Closure(int): void */
    private Closure $pause;

    /**
     * @param  string  $rulePrefix  The names of Shieldon's rules, before their number: letters and digits, starting with a letter.
     * @param  int  $firstPriority  The priority of the first of Shieldon's rules; the next $maxRules - 1 are reserved for the others.
     * @param  int  $maxRules  The most rules Shieldon keeps, 1 to 100.
     * @param  int|null  $valuesPerRule  Ranges per rule: 600 on Front Door and 540 on Application Gateway by default, at most 600.
     * @param  AzureMatchVariable  $matchVariable  The address a Front Door rule compares; Application Gateway rules compare RemoteAddr.
     * @param  bool  $ipv6  Push IPv6 bans too (Front Door only); off by default, since the Front Door reference does not say whether IPMatch takes them.
     * @param  int  $pollMillis  The wait between two reads of a policy still being updated, and before a write is tried again.
     * @param  int  $maxPolls  Reads before the update is reported as still running.
     * @param  (Closure(int): void)|null  $pause  Waits the given milliseconds; usleep() by default.
     *
     * @throws InvalidEdgeSetting when an id, a name or a number is malformed.
     */
    public function __construct(
        private EdgeHttp $http,
        private AzureClientCredentials $credentials,
        private string $subscriptionId,
        private string $resourceGroup,
        private string $policyName,
        private AzureWafPolicyType $type = AzureWafPolicyType::FrontDoor,
        private string $rulePrefix = 'ShieldonBans',
        private int $firstPriority = 90,
        private int $maxRules = 10,
        ?int $valuesPerRule = null,
        private AzureMatchVariable $matchVariable = AzureMatchVariable::SocketAddr,
        private bool $ipv6 = false,
        private Clock $clock = new SystemClock,
        private int $pollMillis = 1000,
        private int $maxPolls = 120,
        ?Closure $pause = null,
    ) {
        if (preg_match('/^[0-9a-fA-F]{8}-(?:[0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}\z/', $subscriptionId) !== 1) {
            throw new InvalidEdgeSetting('The Azure subscription id must be a GUID.', 'azure_subscription_id');
        }

        if (preg_match('/^[-\w.()]{0,89}[-\w()]\z/u', $resourceGroup) !== 1) {
            throw new InvalidEdgeSetting('The Azure resource group must be 1 to 90 letters, digits, periods, underscores, hyphens and parentheses, not ending in a period.', 'azure_resource_group');
        }

        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}\z/', $policyName) !== 1) {
            throw new InvalidEdgeSetting('The Azure WAF policy name must be 1 to 128 letters, digits, periods, underscores and hyphens.', 'azure_policy_name');
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9]{0,99}\z/', $rulePrefix) !== 1) {
            throw new InvalidEdgeSetting('The Azure rule prefix must be letters and digits, starting with a letter, at most 100.', 'azure_rule_prefix');
        }

        if ($maxRules < 1 || $maxRules > self::MAX_RULES) {
            throw new InvalidEdgeSetting('The Azure WAF rules Shieldon keeps must be 1 to 100.', 'azure_max_rules');
        }

        $isGateway = $type === AzureWafPolicyType::ApplicationGateway;

        if ($firstPriority < ($isGateway ? 1 : 0) || ($isGateway && $firstPriority + $maxRules - 1 > 100)) {
            throw new InvalidEdgeSetting('The Azure rule priorities must be at least 0, and from 1 to 100 on Application Gateway, all of them.', 'azure_first_priority');
        }

        $valuesPerRule ??= $isGateway ? self::APPLICATION_GATEWAY_VALUES : self::MAX_VALUES;

        if ($valuesPerRule < 1 || $valuesPerRule > self::MAX_VALUES || $pollMillis < 0 || $maxPolls < 1) {
            throw new InvalidEdgeSetting('The Azure ranges per rule must be 1 to 600, the poll interval at least 0 and the polls at least 1.', 'azure_values_per_rule');
        }

        $this->valuesPerRule = $valuesPerRule;
        $this->pause = $pause ?? static function (int $millis): void {
            usleep($millis * 1000);
        };
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    /**
     * The policy is written whole, so one batch may be as large as the rules hold.
     */
    public function batchSize(): int
    {
        return $this->capacity();
    }

    public function normalize(EdgeEntry $entry): ?EdgeEntry
    {
        if ($entry->family === IpFamily::V4) {
            return $entry;
        }

        return $this->ipv6 && $this->type === AzureWafPolicyType::FrontDoor ? $entry : null;
    }

    public function read(): EdgeSet
    {
        [$policy, $etag] = $this->get();
        [$held, $repeated] = $this->held($policy);

        return new EdgeSet($held, versions: ['policy' => $etag], duplicates: $repeated);
    }

    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet
    {
        for ($attempt = 1; ; $attempt++) {
            [$policy, $etag] = $this->get();
            [$held] = $this->held($policy);

            foreach ($remove as $entry) {
                unset($held[$entry->cidr]);
            }

            foreach ($add as $entry) {
                $held[$entry->cidr] = $entry;
            }

            if (count($held) > $this->capacity()) {
                throw EdgeSyncFailed::tooMany(self::PROVIDER, count($held), $this->capacity(), 'raise azure_max_rules (a policy holds 100 custom rules) or lower max_entries.');
            }

            $this->setRules($policy, [...$this->others($policy), ...$this->build(array_values($held))]);

            $headers = ['Content-Type' => 'application/json'];

            if ($etag !== '') {
                $headers['If-Match'] = $etag;
            }

            $response = $this->send('PUT', $headers, EdgeJson::encode($policy));

            if ($response->isSuccessful()) {
                return $current->with($add, $remove, ['policy' => $this->settle($response)]);
            }

            if ($attempt < self::MAX_ATTEMPTS && in_array($response->status, [409, 412], true)) {
                ($this->pause)($this->pollMillis);

                continue;
            }

            throw $this->refused($response);
        }
    }

    /**
     * The most entries the rules hold.
     */
    public function capacity(): int
    {
        return $this->maxRules * $this->valuesPerRule;
    }

    /**
     * The etag of the policy once the write is done: at once for a 200 or
     * 201 that says so, after polling the policy for a 202 or an update
     * still in progress.
     *
     * @throws EdgeSyncFailed when the update failed or is still running after the last poll.
     */
    private function settle(EdgeResponse $response): string
    {
        $policy = self::decode($response->body);
        $pending = $response->status === 202 || $policy === null;

        for ($poll = 0; ; $poll++) {
            $state = self::prop(self::prop($policy, 'properties'), 'provisioningState');

            if ($state === 'Failed' || $state === 'Canceled') {
                throw EdgeSyncFailed::operationFailed(self::PROVIDER, sprintf('the policy update ended %s', $state));
            }

            if (! $pending && ($state === null || $state === 'Succeeded')) {
                $etag = self::prop($policy, 'etag');

                return is_string($etag) ? $etag : '';
            }

            if ($poll >= $this->maxPolls) {
                throw EdgeSyncFailed::stillPending(self::PROVIDER, intdiv($this->pollMillis * $this->maxPolls, 1000));
            }

            ($this->pause)($this->pollMillis);
            [$policy] = $this->get();
            $pending = false;
        }
    }

    /**
     * The policy as Azure holds it, and its etag ('' without one).
     *
     * @return array{stdClass, string}
     *
     * @throws EdgeSyncFailed
     */
    private function get(): array
    {
        $response = $this->send('GET', ['Accept' => 'application/json']);
        $policy = self::decode($response->body);

        if (! $response->isSuccessful()) {
            throw $this->refused($response);
        }

        if ($policy === null || ! self::prop($policy, 'properties') instanceof stdClass) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'a policy without properties');
        }

        $etag = self::prop($policy, 'etag') ?? $response->header('etag');

        return [$policy, is_string($etag) ? $etag : ''];
    }

    /**
     * The entries Shieldon's rules hold, keyed by CIDR, and the values
     * that repeat one.
     *
     * @return array{array<string, EdgeEntry>, list<string>}
     *
     * @throws EdgeSyncFailed when a value cannot be read.
     */
    private function held(stdClass $policy): array
    {
        $held = [];
        $repeated = [];
        $valuesKey = $this->type === AzureWafPolicyType::FrontDoor ? 'matchValue' : 'matchValues';

        foreach ($this->rules($policy) as $rule) {
            if (! $this->isOurs($rule)) {
                continue;
            }

            $conditions = self::prop($rule, 'matchConditions');

            foreach (is_array($conditions) ? $conditions : [] as $condition) {
                $values = self::prop($condition, $valuesKey);

                if (self::prop($condition, 'operator') !== 'IPMatch' || ! is_array($values)) {
                    continue;
                }

                foreach ($values as $value) {
                    try {
                        $entry = new EdgeEntry(is_string($value) ? $value : '');
                    } catch (InvalidArgumentException) {
                        throw EdgeSyncFailed::unexpected(self::PROVIDER, 'a value of Shieldon\'s rules that is not an IP address');
                    }

                    if (isset($held[$entry->cidr])) {
                        $repeated[] = (string) $value;

                        continue;
                    }

                    $held[$entry->cidr] = $entry;
                }
            }
        }

        return [$held, $repeated];
    }

    /**
     * The policy's custom rules that are not Shieldon's, as they are.
     *
     * @return list<mixed>
     *
     * @throws EdgeSyncFailed when one of them holds a priority reserved for Shieldon's rules.
     */
    private function others(stdClass $policy): array
    {
        $others = [];
        $last = $this->firstPriority + $this->maxRules - 1;

        foreach ($this->rules($policy) as $rule) {
            if ($this->isOurs($rule)) {
                continue;
            }

            $priority = self::prop($rule, 'priority');

            if (is_int($priority) && $priority >= $this->firstPriority && $priority <= $last) {
                $name = self::prop($rule, 'name');

                throw EdgeSyncFailed::unexpected(self::PROVIDER, sprintf(
                    'the custom rule "%s" has priority %d, which is kept for Shieldon\'s rules (%d to %d); move it or change azure_first_priority',
                    is_string($name) ? substr($name, 0, 128) : '',
                    $priority,
                    $this->firstPriority,
                    $last,
                ));
            }

            $others[] = $rule;
        }

        return $others;
    }

    /**
     * Shieldon's rules for $entries, $valuesPerRule each.
     *
     * @param  list<EdgeEntry>  $entries
     * @return list<array<string, mixed>>
     */
    private function build(array $entries): array
    {
        $rules = [];

        foreach (array_chunk($entries, $this->valuesPerRule) as $i => $chunk) {
            $values = array_map(static fn (EdgeEntry $entry): string => $entry->notation(), $chunk);
            $name = $this->rulePrefix.($i + 1);
            $priority = $this->firstPriority + $i;

            $rules[] = $this->type === AzureWafPolicyType::FrontDoor
                ? [
                    'name' => $name,
                    'priority' => $priority,
                    'enabledState' => 'Enabled',
                    'ruleType' => 'MatchRule',
                    'matchConditions' => [[
                        'matchVariable' => $this->matchVariable->value,
                        'operator' => 'IPMatch',
                        'negateCondition' => false,
                        'matchValue' => $values,
                    ]],
                    'action' => 'Block',
                ]
                : [
                    'name' => $name,
                    'priority' => $priority,
                    'state' => 'Enabled',
                    'ruleType' => 'MatchRule',
                    'matchConditions' => [[
                        'matchVariables' => [['variableName' => 'RemoteAddr']],
                        'operator' => 'IPMatch',
                        'matchValues' => $values,
                    ]],
                    'action' => 'Block',
                ];
        }

        return $rules;
    }

    private function isOurs(mixed $rule): bool
    {
        $name = self::prop($rule, 'name');

        return is_string($name) && preg_match('/^'.$this->rulePrefix.'[1-9][0-9]{0,2}\z/', $name) === 1;
    }

    /**
     * The custom rules: properties.customRules.rules on Front Door,
     * properties.customRules on Application Gateway.
     *
     * @return list<mixed>
     */
    private function rules(stdClass $policy): array
    {
        $rules = self::prop($policy, 'properties');
        $rules = self::prop($rules, 'customRules');

        if ($this->type === AzureWafPolicyType::FrontDoor) {
            $rules = self::prop($rules, 'rules');
        }

        return is_array($rules) ? array_values($rules) : [];
    }

    /**
     * @param  stdClass  $policy  As get() returned it, with its properties.
     * @param  list<mixed>  $rules
     */
    private function setRules(stdClass $policy, array $rules): void
    {
        /** @var stdClass $properties */
        $properties = $policy->properties;

        if ($this->type === AzureWafPolicyType::ApplicationGateway) {
            $properties->customRules = $rules;

            return;
        }

        $list = self::prop($properties, 'customRules');

        if (! $list instanceof stdClass) {
            $list = new stdClass;
            $properties->customRules = $list;
        }

        $list->rules = $rules;
    }

    /**
     * Send one request for the policy, signed in.
     *
     * @param  array<string, string>  $headers
     *
     * @throws EdgeSyncFailed when Azure cannot be reached or refuses the sign-in.
     */
    private function send(string $method, array $headers, string $body = ''): EdgeResponse
    {
        $headers['Authorization'] = 'Bearer '.$this->credentials->accessToken($this->http, $this->clock);
        [$kind, $version] = $this->type === AzureWafPolicyType::FrontDoor
            ? ['FrontDoorWebApplicationFirewallPolicies', self::FRONT_DOOR_API]
            : ['ApplicationGatewayWebApplicationFirewallPolicies', self::APPLICATION_GATEWAY_API];

        $url = sprintf(
            '%s/subscriptions/%s/resourceGroups/%s/providers/Microsoft.Network/%s/%s?api-version=%s',
            self::ARM,
            $this->subscriptionId,
            rawurlencode($this->resourceGroup),
            $kind,
            $this->policyName,
            $version,
        );

        return $this->http->send(self::PROVIDER, $method, $url, $headers, $body);
    }

    /**
     * Azure's error: {"error": {"code", "message"}}, or {"code", "message"} on Front Door.
     */
    private function refused(EdgeResponse $response): EdgeSyncFailed
    {
        $json = $response->json() ?? [];
        $error = is_array($json['error'] ?? null) ? $json['error'] : $json;
        $code = $error['code'] ?? null;
        $message = $error['message'] ?? null;
        $detail = trim((is_string($code) ? $code : '').(is_string($message) ? ': '.$message : ''), ': ');

        return EdgeSyncFailed::refused(self::PROVIDER, $response->status, $detail);
    }

    /**
     * A JSON object, kept as objects so that what is written back keeps
     * "{}" where Azure sent one, or null.
     */
    private static function decode(string $body): ?stdClass
    {
        $decoded = json_decode($body);

        return $decoded instanceof stdClass ? $decoded : null;
    }

    private static function prop(mixed $object, string $name): mixed
    {
        return $object instanceof stdClass && property_exists($object, $name) ? $object->{$name} : null;
    }
}
