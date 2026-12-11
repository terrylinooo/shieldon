<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\AzureClientCredentials;
use Shieldon\Core\Edge\AzureWafPolicy;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\AzureMatchVariable;
use Shieldon\Core\Enums\AzureWafPolicyType;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeAzure;
use Shieldon\Tests\Core\Fakes\ScriptedEdgeHttp;

function azureCredentials(string $secret = FakeAzure::SECRET): AzureClientCredentials
{
    return new AzureClientCredentials(FakeAzure::TENANT, FakeAzure::CLIENT, $secret);
}

function azureWaf(EdgeHttp $http, array &$pauses = [], bool $frontDoor = true, array $options = [], ?FrozenClock $clock = null): AzureWafPolicy
{
    return new AzureWafPolicy(
        $http,
        $options['credentials'] ?? azureCredentials(),
        FakeAzure::SUBSCRIPTION,
        'rg-web',
        $frontDoor ? 'ShieldonPolicy' : 'shieldon-policy',
        $frontDoor ? AzureWafPolicyType::FrontDoor : AzureWafPolicyType::ApplicationGateway,
        maxRules: $options['maxRules'] ?? 10,
        valuesPerRule: $options['valuesPerRule'] ?? null,
        matchVariable: $options['matchVariable'] ?? AzureMatchVariable::SocketAddr,
        ipv6: $options['ipv6'] ?? false,
        clock: $clock ?? new FrozenClock(1_765_000_000),
        maxPolls: $options['maxPolls'] ?? 120,
        pause: function (int $millis) use (&$pauses) {
            $pauses[] = $millis;
        },
    );
}

function expectAzureFailure(Closure $run, string $message): void
{
    try {
        $run();
    } catch (EdgeSyncFailed $e) {
        expect($e->getMessage())->toBe($message)->not->toContain(FakeAzure::SECRET)
            ->and($e->provider)->toBe('Azure WAF');

        return;
    }

    throw new LogicException('Nothing was thrown.');
}

/**
 * @param  list<string>  $values
 */
function frontDoorRule(string $name, int $priority, array $values): array
{
    return [
        'name' => $name,
        'priority' => $priority,
        'enabledState' => 'Enabled',
        'ruleType' => 'MatchRule',
        'matchConditions' => [['matchVariable' => 'SocketAddr', 'operator' => 'IPMatch', 'negateCondition' => false, 'matchValue' => $values]],
        'action' => 'Block',
    ];
}

it('signs in with the client secret and keeps the token until it is about to expire', function () {
    $api = new FakeAzure;
    $clock = new FrozenClock(1_765_000_000);
    $waf = azureWaf($api, clock: $clock);

    $waf->read();
    $waf->read();
    $clock->advance(3599 - 60);
    $waf->read();

    expect($api->signIns)->toBe(2)
        ->and($api->requests[0]['headers']['Content-Type'])->toBe('application/x-www-form-urlencoded')
        ->and($api->requests[1]['headers']['Authorization'])->toBe('Bearer '.FakeAzure::TOKEN);
});

it('reports a sign-in Entra ID refuses, with the secret redacted', function () {
    $http = new ScriptedEdgeHttp(fn () => new EdgeResponse(401, (string) json_encode(['error' => 'invalid_client', 'error_description' => 'AADSTS7000215: Invalid client secret provided: '.FakeAzure::SECRET])));

    expectAzureFailure(fn () => azureWaf($http)->read(), 'Azure WAF could not sign in (HTTP 401): invalid_client: AADSTS7000215: Invalid client secret provided: [redacted]');
});

it('reads only Shieldon\'s rules, with the policy\'s etag', function () {
    $api = new FakeAzure;
    $api->setRules([...$api->rules(), frontDoorRule('ShieldonBans1', 90, ['192.0.2.44', '198.51.100.7/32']), frontDoorRule('ShieldonBans2', 91, ['192.0.2.44/32', '2001:db8::/48']), frontDoorRule('ShieldonBansOld', 200, ['203.0.113.1'])]);

    $set = azureWaf($api)->read();

    expect(array_map(fn (EdgeEntry $e) => $e->cidr, $set->entries()))->toBe(['192.0.2.44/32', '198.51.100.7/32', '2001:db8::/48'])
        ->and($set->duplicates())->toBe(['192.0.2.44/32'])
        ->and($set->version('policy'))->toBe('W/"2"');
});

it('splits the entries across rules and keeps everything else in the policy as it was', function () {
    $api = new FakeAzure;
    $api->setRules([...$api->rules(), frontDoorRule('ShieldonBans1', 90, ['192.0.2.44', '192.0.2.45']), frontDoorRule('ShieldonBans3', 92, ['192.0.2.46'])]);
    $waf = azureWaf($api, options: ['valuesPerRule' => 2]);
    $current = $waf->read();

    $after = $waf->apply($current, [new EdgeEntry('203.0.113.9', Reason::ManualBan), new EdgeEntry('203.0.113.0/28')], [new EdgeEntry('192.0.2.45')]);
    $put = json_decode(end($api->requests)['body']);

    expect($api->ours())->toBe([
        'ShieldonBans1' => [90, ['192.0.2.44', '192.0.2.46']],
        'ShieldonBans2' => [91, ['203.0.113.9', '203.0.113.0/28']],
    ])
        ->and($api->rules()[0]['name'])->toBe('AllowOffice')
        ->and($api->rules()[1])->toBe(frontDoorRule('ShieldonBans1', 90, ['192.0.2.44', '192.0.2.46']))
        ->and($put->tags)->toEqual(new stdClass)
        ->and($put->sku->name)->toBe('Premium_AzureFrontDoor')
        ->and($put->properties->managedRules->managedRuleSets[0]->ruleSetType)->toBe('Microsoft_DefaultRuleSet')
        ->and(end($api->requests)['headers']['If-Match'])->toBe('W/"2"')
        ->and($after->version('policy'))->toBe('W/"3"')
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $after->entries()))->toBe(['192.0.2.44/32', '192.0.2.46/32', '203.0.113.9/32', '203.0.113.0/28']);

    $waf->apply($after, [], [new EdgeEntry('192.0.2.44'), new EdgeEntry('192.0.2.46'), new EdgeEntry('203.0.113.9'), new EdgeEntry('203.0.113.0/28')]);

    expect($api->ours())->toBe([])->and($api->rules())->toHaveCount(1);
});

it('writes Application Gateway rules in its own shape, IPv4 only', function () {
    $api = new FakeAzure(frontDoor: false);
    $waf = azureWaf($api, frontDoor: false);

    $waf->apply($waf->read(), [new EdgeEntry('203.0.113.9')], []);

    expect($api->rules()[1])->toBe([
        'name' => 'ShieldonBans1',
        'priority' => 90,
        'state' => 'Enabled',
        'ruleType' => 'MatchRule',
        'matchConditions' => [['matchVariables' => [['variableName' => 'RemoteAddr']], 'operator' => 'IPMatch', 'matchValues' => ['203.0.113.9']]],
        'action' => 'Block',
    ])
        ->and($waf->read()->count())->toBe(1)
        ->and($waf->normalize(new EdgeEntry('2001:db8::1')))->toBeNull()
        ->and(azureWaf($api, frontDoor: false, options: ['ipv6' => true])->normalize(new EdgeEntry('2001:db8::1')))->toBeNull()
        ->and($waf->batchSize())->toBe(5400)
        ->and($waf->valuesPerRule)->toBe(540);
});

it('takes IPv6 on Front Door only when asked, and compares the address chosen', function () {
    $api = new FakeAzure;
    $waf = azureWaf($api, options: ['ipv6' => true, 'matchVariable' => AzureMatchVariable::RemoteAddr]);

    $waf->apply(new EdgeSet, [new EdgeEntry('2001:db8::1')], []);

    expect(azureWaf($api)->normalize(new EdgeEntry('2001:db8::1')))->toBeNull()
        ->and($waf->normalize(new EdgeEntry('2001:db8::1')))->not->toBeNull()
        ->and($api->rules()[1]['matchConditions'][0]['matchVariable'])->toBe('RemoteAddr')
        ->and($waf->provider())->toBe('Azure WAF')
        ->and($waf->batchSize())->toBe(6000);
});

it('creates the Front Door rule list when the policy has none', function () {
    $api = new FakeAzure;
    unset($api->policy->properties->customRules);

    azureWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($api->ours())->toBe(['ShieldonBans1' => [90, ['203.0.113.9']]]);
});

it('reads again and keeps a change made meanwhile when the etag is stale', function () {
    $api = new FakeAzure;
    $pauses = [];
    $puts = 0;
    $api->beforePut = function (FakeAzure $api) use (&$puts) {
        if ($puts++ === 0) {
            $api->setRules([...$api->rules(), frontDoorRule('ShieldonBans1', 90, ['9.9.9.9'])]);
        }
    };

    azureWaf($api, $pauses)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($api->ours())->toBe(['ShieldonBans1' => [90, ['9.9.9.9', '203.0.113.9']]])
        ->and($pauses)->toBe([1000])
        ->and(array_count_values(array_column($api->requests, 'method'))['PUT'])->toBe(2);
});

it('gives up after three conflicts', function () {
    $api = new FakeAzure;
    $api->beforePut = fn (FakeAzure $api) => $api->setRules($api->rules());

    expectAzureFailure(fn () => azureWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Azure WAF answered with HTTP 412: PreconditionFailed: The condition specified using HTTP conditional header(s) is not met.');
});

it('waits for a Front Door update Azure accepted to finish', function () {
    $api = new FakeAzure;
    $api->accepted = true;
    $api->updatingReads = 2;
    $pauses = [];

    $after = azureWaf($api, $pauses)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($pauses)->toBe([1000, 1000])
        ->and($after->version('policy'))->toBe($api->policy->etag);

    $api->updatingReads = 10;

    expectAzureFailure(fn () => azureWaf($api, options: ['maxPolls' => 2])->apply(new EdgeSet, [new EdgeEntry('203.0.113.10')], []), 'Azure WAF was still applying the change after about 2 seconds; the next run picks up where it stands.');
});

it('reports an update that ended Failed', function () {
    $calls = 0;
    $policy = '{"properties": {"customRules": {"rules": []}}, "etag": "e1"}';
    $http = new ScriptedEdgeHttp(function (string $method, string $url) use (&$calls, $policy) {
        return match (true) {
            str_contains($url, 'login') => new EdgeResponse(200, '{"access_token": "'.FakeAzure::TOKEN.'", "expires_in": 3600}'),
            $method === 'PUT' => new EdgeResponse(202, ''),
            ++$calls === 1 => new EdgeResponse(200, $policy),
            default => new EdgeResponse(200, '{"properties": {"provisioningState": "Failed"}}'),
        };
    });

    expectAzureFailure(fn () => azureWaf($http)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Azure WAF could not apply the change: the policy update ended Failed');
});

it('takes the etag from the header and writes without If-Match when there is none', function () {
    $answers = [
        new EdgeResponse(200, '{"properties": {}}', ['etag' => 'from-header']),
        new EdgeResponse(200, '{"properties": {}}'),
        new EdgeResponse(200, '{"properties": {}}'),
        new EdgeResponse(200, '{"properties": {"provisioningState": "Succeeded"}}'),
    ];
    $http = new ScriptedEdgeHttp(function (string $method, string $url) use (&$answers) {
        return str_contains($url, 'login') ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}') : array_shift($answers);
    });
    $waf = azureWaf($http);

    expect($waf->read()->version('policy'))->toBe('from-header');

    $after = $waf->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($http->requests[3]['headers'])->not->toHaveKey('If-Match')
        ->and($after->version('policy'))->toBe('');
});

it('refuses more entries than the rules hold', function () {
    $api = new FakeAzure;

    expectAzureFailure(
        fn () => azureWaf($api, options: ['maxRules' => 1, 'valuesPerRule' => 2])->apply(new EdgeSet, [new EdgeEntry('203.0.113.1'), new EdgeEntry('203.0.113.2'), new EdgeEntry('203.0.113.3')], []),
        'Azure WAF can hold 2 entries here and 3 are wanted; raise azure_max_rules (a policy holds 100 custom rules) or lower max_entries.',
    );
});

it('refuses to take over a priority another rule holds', function () {
    $api = new FakeAzure;
    $api->setRules([...$api->rules(), ['name' => 'Geo', 'priority' => 95, 'ruleType' => 'MatchRule', 'action' => 'Block', 'matchConditions' => []]]);

    expectAzureFailure(
        fn () => azureWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []),
        'Azure WAF gave an unexpected answer: the custom rule "Geo" has priority 95, which is kept for Shieldon\'s rules (90 to 99); move it or change azure_first_priority.',
    );
});

it('syncs the policy with the site\'s permanent bans, end to end', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $rules->save(Rule::deny('2606:4700::1', Reason::ManualBan, $clock->now()));
    $api = new FakeAzure;
    $api->setRules([...$api->rules(), frontDoorRule('ShieldonBans1', 90, ['3.3.3.3'])]);
    $sync = new EdgeSync(new DesiredBlocklist($rules), ['azure' => azureWaf($api)]);

    expect($sync->run()['azure']->summary())->toBe('azure (Azure WAF): 1 added, 1 removed, 0 unchanged; left out: 1 unsupported')
        ->and($api->ours())->toBe(['ShieldonBans1' => [90, ['1.1.1.1']]])
        ->and($sync->run()['azure']->summary())->toBe('azure (Azure WAF): 0 added, 0 removed, 1 unchanged; left out: 1 unsupported');
});

it('reports Azure\'s errors', function (EdgeResponse $answer, string $message) {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'login') ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}') : $answer);

    expectAzureFailure(fn () => azureWaf($http)->read(), $message);
})->with([
    'ARM error' => [FakeAzure::error(403, 'AuthorizationFailed', 'The client does not have authorization to perform action.'), 'Azure WAF answered with HTTP 403: AuthorizationFailed: The client does not have authorization to perform action.'],
    'Front Door error' => [new EdgeResponse(400, '{"code": "BadRequest", "message": "Invalid policy"}'), 'Azure WAF answered with HTTP 400: BadRequest: Invalid policy'],
    'HTML' => [new EdgeResponse(503, '<html>'), 'Azure WAF answered with HTTP 503.'],
    'not an object' => [new EdgeResponse(200, '[]'), 'Azure WAF gave an unexpected answer: a policy without properties.'],
    'no properties' => [new EdgeResponse(200, '{"name": "x"}'), 'Azure WAF gave an unexpected answer: a policy without properties.'],
    'unreadable value' => [new EdgeResponse(200, '{"properties": {"customRules": {"rules": [{"name": "ShieldonBans1", "matchConditions": [{"operator": "IPMatch", "matchValue": ["nope"]}]}]}}}'), 'Azure WAF gave an unexpected answer: a value of Shieldon\'s rules that is not an IP address.'],
]);

it('skips conditions of its rules that are not IP matches', function () {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'login')
        ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}')
        : new EdgeResponse(200, '{"properties": {"customRules": {"rules": [{"name": "ShieldonBans1", "matchConditions": [{"operator": "GeoMatch", "matchValue": ["TW"]}, {"operator": "IPMatch"}]}, {"name": "ShieldonBans2", "matchConditions": "x"}, "junk"]}}}'));

    expect(azureWaf($http)->read()->count())->toBe(0);
});

it('waits with usleep by default', function () {
    $api = new FakeAzure;
    $api->accepted = true;
    $waf = new AzureWafPolicy($api, azureCredentials(), FakeAzure::SUBSCRIPTION, 'rg-web', 'ShieldonPolicy', pollMillis: 1);

    $waf->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($api->ours())->toBe(['ShieldonBans1' => [90, ['203.0.113.9']]]);
});

it('refuses malformed settings', function (array $args, string $key) {
    try {
        new AzureWafPolicy(new FakeAzure, azureCredentials(), ...$args);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key);

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'subscription' => [['sub', 'rg', 'p'], 'azure_subscription_id'],
    'resource group ending in a period' => [[FakeAzure::SUBSCRIPTION, 'rg.', 'p'], 'azure_resource_group'],
    'policy' => [[FakeAzure::SUBSCRIPTION, 'rg', 'a/b'], 'azure_policy_name'],
    'prefix' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'Shieldon-Bans'], 'azure_rule_prefix'],
    'no rules' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'S', 1, 0], 'azure_max_rules'],
    'too many rules' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'S', 1, 101], 'azure_max_rules'],
    'negative priority' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'S', -1], 'azure_first_priority'],
    'gateway priority 0' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::ApplicationGateway, 'S', 0], 'azure_first_priority'],
    'gateway priorities past 100' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::ApplicationGateway, 'S', 95, 10], 'azure_first_priority'],
    'values per rule' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'S', 1, 1, 601], 'azure_values_per_rule'],
    'no polls' => [[FakeAzure::SUBSCRIPTION, 'rg', 'p', AzureWafPolicyType::FrontDoor, 'S', 1, 1, null, AzureMatchVariable::SocketAddr, false, new FrozenClock, 10, 0], 'azure_values_per_rule'],
]);

it('refuses malformed credentials without quoting the secret', function (array $args, string $key) {
    try {
        new AzureClientCredentials(...$args);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->not->toContain('se cret');

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'tenant' => [['contoso tenant', FakeAzure::CLIENT, FakeAzure::SECRET], 'azure_tenant_id'],
    'client' => [[FakeAzure::TENANT, 'app', FakeAzure::SECRET], 'azure_client_id'],
    'secret' => [[FakeAzure::TENANT, FakeAzure::CLIENT, 'se cret'], 'azure_client_secret'],
]);

it('keeps the client secret and the token out of var_dump() and serialize()', function () {
    $credentials = azureCredentials();
    $credentials->accessToken(new FakeAzure, new FrozenClock(1_765_000_000));
    $waf = azureWaf(new FakeAzure, options: ['credentials' => $credentials]);

    ob_start();
    var_dump($waf);
    $dump = (string) ob_get_clean();

    expect($dump)->not->toContain(FakeAzure::SECRET)->not->toContain(FakeAzure::TOKEN)->toContain('[redacted]')
        ->and(fn () => serialize($waf))->toThrow(Exception::class)
        ->and(fn () => serialize($credentials))->toThrow(LogicException::class);
});
