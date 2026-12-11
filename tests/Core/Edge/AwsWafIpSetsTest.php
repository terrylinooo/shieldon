<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\AwsWafIpSets;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\AwsWafScope;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeAwsWaf;
use Shieldon\Tests\Core\Fakes\ScriptedEdgeHttp;

function awsWaf(EdgeHttp $http, array &$pauses = [], bool $ipv6 = true, ?string $sessionToken = null): AwsWafIpSets
{
    return new AwsWafIpSets(
        $http,
        FakeAwsWaf::KEY,
        FakeAwsWaf::SECRET,
        'us-east-1',
        ipv4SetName: 'shieldon-v4',
        ipv4SetId: FakeAwsWaf::V4_ID,
        ipv6SetName: $ipv6 ? 'shieldon-v6' : null,
        ipv6SetId: $ipv6 ? FakeAwsWaf::V6_ID : null,
        sessionToken: $sessionToken,
        clock: new FrozenClock(new DateTimeImmutable('2026-12-01T08:00:00Z')),
        pause: function (int $millis) use (&$pauses) {
            $pauses[] = $millis;
        },
    );
}

function expectAwsFailure(Closure $run, string $message): void
{
    try {
        $run();
    } catch (EdgeSyncFailed $e) {
        expect($e->getMessage())->toBe($message)->not->toContain(FakeAwsWaf::SECRET)
            ->and($e->provider)->toBe('AWS WAF');

        return;
    }

    throw new LogicException('Nothing was thrown.');
}

it('reads both IP sets, signed, with their lock tokens', function () {
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V4_ID]['Addresses'] = ['192.0.2.44/32', '198.51.100.0/24', '192.0.2.44/32'];
    $api->sets[FakeAwsWaf::V6_ID]['Addresses'] = ['1111:0000:0000:0000:0000:0000:0000:0111/128'];

    $set = awsWaf($api)->read();

    expect(array_map(fn (EdgeEntry $e) => $e->cidr, $set->entries()))->toBe(['192.0.2.44/32', '198.51.100.0/24', '1111::111/128'])
        ->and($set->version('ipv4'))->toBe($api->sets[FakeAwsWaf::V4_ID]['LockToken'])
        ->and($set->version('ipv6'))->toBe($api->sets[FakeAwsWaf::V6_ID]['LockToken'])
        ->and($set->duplicates())->toBe(['ipv4 192.0.2.44/32'])
        ->and($api->actions())->toBe(['AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.GetIPSet'])
        ->and(json_decode($api->requests[0]['body'], true))->toBe(['Name' => 'shieldon-v4', 'Id' => FakeAwsWaf::V4_ID, 'Scope' => 'REGIONAL'])
        ->and($api->requests[0]['headers']['X-Amz-Date'])->toBe('20261201T080000Z')
        ->and($api->requests[0]['headers']['Authorization'])->toStartWith('AWS4-HMAC-SHA256 Credential='.FakeAwsWaf::KEY.'/20261201/us-east-1/wafv2/aws4_request, SignedHeaders=content-type;host;x-amz-date;x-amz-target, Signature=');
});

it('updates only the sets a batch touches, with fresh lock tokens, keeping the description', function () {
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V4_ID]['Addresses'] = ['192.0.2.44/32', '198.51.100.0/24'];
    $list = awsWaf($api);
    $current = $list->read();
    $api->requests = [];

    $after = $list->apply($current, [new EdgeEntry('203.0.113.9', Reason::ManualBan), new EdgeEntry('2001:db8::/48')], [new EdgeEntry('192.0.2.44')]);

    expect($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['198.51.100.0/24', '203.0.113.9/32'])
        ->and($api->sets[FakeAwsWaf::V4_ID]['Description'])->toBe('Shieldon bans')
        ->and($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe(['2001:db8::/48'])
        ->and($api->sets[FakeAwsWaf::V6_ID])->not->toHaveKey('Description')
        ->and($api->actions())->toBe(['AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.UpdateIPSet', 'AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.UpdateIPSet'])
        ->and($after->version('ipv4'))->toBe($api->sets[FakeAwsWaf::V4_ID]['LockToken'])
        ->and($after->version('ipv6'))->toBe($api->sets[FakeAwsWaf::V6_ID]['LockToken'])
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $after->entries()))->toBe(['198.51.100.0/24', '203.0.113.9/32', '2001:db8::/48']);

    $api->requests = [];
    $list->apply($after, [], [new EdgeEntry('2001:db8::/48')]);

    expect($api->actions())->toBe(['AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.UpdateIPSet'])
        ->and($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe([]);
});

it('removes duplicate addresses by writing the set once more', function () {
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V4_ID]['Addresses'] = ['192.0.2.44/32', '192.0.2.44/32'];
    $list = awsWaf($api);

    $after = $list->apply($list->read(), [], []);

    expect($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['192.0.2.44/32'])
        ->and($after->duplicates())->toBe([])
        ->and(array_count_values($api->actions())['AWSWAF_20190729.UpdateIPSet'])->toBe(1);
});

it('reads again and keeps a change made meanwhile when the lock token is stale', function () {
    $api = new FakeAwsWaf;
    $list = awsWaf($api);
    $current = $list->read();
    $edits = 0;
    $api->beforeUpdate = function (FakeAwsWaf $api) use (&$edits) {
        if ($edits++ === 0) {
            $api->sets[FakeAwsWaf::V4_ID]['Addresses'][] = '9.9.9.9/32';
            $api->sets[FakeAwsWaf::V4_ID]['LockToken'] = $api->token();
        }
    };

    $list->apply($current, [new EdgeEntry('203.0.113.9')], []);

    expect($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['9.9.9.9/32', '203.0.113.9/32'])
        ->and($api->actions())->toBe([
            'AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.GetIPSet',
            'AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.UpdateIPSet',
            'AWSWAF_20190729.GetIPSet', 'AWSWAF_20190729.UpdateIPSet',
        ]);
});

it('gives up after three stale lock tokens', function () {
    $api = new FakeAwsWaf;
    $api->beforeUpdate = fn (FakeAwsWaf $api) => $api->sets[FakeAwsWaf::V4_ID]['LockToken'] = $api->token();

    expectAwsFailure(
        fn () => awsWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []),
        'AWS WAF answered with HTTP 400: WAFOptimisticLockException: AWS WAF couldn’t save your changes because someone changed the resource after you started to edit it. Reapply your changes.',
    );
    expect(array_count_values($api->actions())['AWSWAF_20190729.UpdateIPSet'])->toBe(AwsWafIpSets::MAX_ATTEMPTS);
});

it('waits longer each time an update is throttled', function () {
    $api = new FakeAwsWaf;
    $api->throttle = 2;
    $pauses = [];

    awsWaf($api, $pauses)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($pauses)->toBe([1000, 2000])
        ->and($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['203.0.113.9/32']);

    $api->throttle = 3;

    expectAwsFailure(fn () => awsWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.10')], []), 'AWS WAF answered with HTTP 400: ThrottlingException: Rate exceeded');
});

it('waits with usleep by default', function () {
    $api = new FakeAwsWaf;
    $api->throttle = 1;
    $list = new AwsWafIpSets($api, FakeAwsWaf::KEY, FakeAwsWaf::SECRET, 'us-east-1', ipv4SetName: 'shieldon-v4', ipv4SetId: FakeAwsWaf::V4_ID, retryMillis: 1);

    $list->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['203.0.113.9/32']);
});

it('refuses to fill a set past its 10,000 addresses', function () {
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V4_ID]['Addresses'] = array_map(fn (int $i) => long2ip(0x08000000 + $i).'/32', range(1, 10_000));

    expectAwsFailure(
        fn () => awsWaf($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []),
        'AWS WAF can hold 10000 entries here and 10001 are wanted; lower max_entries.',
    );
    expect($api->actions())->not->toContain('AWSWAF_20190729.UpdateIPSet');
});

it('works with CloudFront and temporary credentials', function () {
    $api = new FakeAwsWaf('CLOUDFRONT');
    $list = new AwsWafIpSets($api, FakeAwsWaf::KEY, FakeAwsWaf::SECRET, 'us-east-1', AwsWafScope::CloudFront, ipv6SetName: 'shieldon-v6', ipv6SetId: FakeAwsWaf::V6_ID, sessionToken: 'FwoGZXIvYXdzEJr-session');

    $list->apply($list->read(), [new EdgeEntry('2001:db8::1')], []);

    expect($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe(['2001:db8::1/128'])
        ->and(json_decode($api->requests[0]['body'], true)['Scope'])->toBe('CLOUDFRONT')
        ->and($api->requests[0]['headers']['X-Amz-Security-Token'])->toBe('FwoGZXIvYXdzEJr-session')
        ->and($api->requests[0]['headers']['Authorization'])->toContain('SignedHeaders=content-type;host;x-amz-date;x-amz-security-token;x-amz-target,');
});

it('syncs the IP sets with the site\'s permanent bans, end to end', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $rules->save(Rule::deny('2606:4700::1', Reason::ManualBan, $clock->now()));
    $rules->save(Rule::deny('2.2.2.2', Reason::SecondlyLimit, $clock->now()->modify('-1 hour')));
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V4_ID]['Addresses'] = ['2.2.2.2/32', '3.3.3.3/32'];
    $sync = new EdgeSync(new DesiredBlocklist($rules), ['aws' => awsWaf($api)]);

    expect($sync->run(dryRun: true)['aws']->summary())->toBe('aws (AWS WAF): dry run, would add 2 and remove 1, 1 unchanged')
        ->and($api->actions())->not->toContain('AWSWAF_20190729.UpdateIPSet');

    expect($sync->run()['aws']->summary())->toBe('aws (AWS WAF): 2 added, 1 removed, 1 unchanged')
        ->and($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['2.2.2.2/32', '1.1.1.1/32'])
        ->and($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe(['2606:4700::1/128']);

    $rules->delete('2606:4700::1');

    expect($sync->run()['aws']->summary())->toBe('aws (AWS WAF): 0 added, 1 removed, 2 unchanged')
        ->and($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe([]);
});

it('files a hand-made IPv4-mapped item of the IPv6 set apart from the IPv4 ban, and drops it', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $api = new FakeAwsWaf;
    $api->sets[FakeAwsWaf::V6_ID]['Addresses'] = ['::ffff:1.1.1.1/128', '2001:db8::/48'];
    $list = awsWaf($api);

    expect(array_map(fn (EdgeEntry $e) => $e->cidr, $list->read()->entries()))->toBe(['2001:db8::/48'])
        ->and($list->read()->duplicates())->toBe(['ipv6 ::ffff:1.1.1.1/128']);

    $sync = new EdgeSync(new DesiredBlocklist($rules), ['aws' => $list]);

    expect($sync->run()['aws']->summary())->toBe('aws (AWS WAF): 1 added, 2 removed, 0 unchanged; 1 duplicate items')
        ->and($api->sets[FakeAwsWaf::V4_ID]['Addresses'])->toBe(['1.1.1.1/32'])
        ->and($api->sets[FakeAwsWaf::V6_ID]['Addresses'])->toBe([])
        ->and($list->read()->duplicates())->toBe([]);
});

it('holds IPv4 and IPv6, but neither without its set nor /0', function () {
    $both = awsWaf(new FakeAwsWaf);
    $v4 = awsWaf(new FakeAwsWaf, ipv6: false);

    expect($both->normalize(new EdgeEntry('2001:db8::1')))->not->toBeNull()
        ->and($v4->normalize(new EdgeEntry('2001:db8::1')))->toBeNull()
        ->and($v4->normalize(new EdgeEntry('1.0.0.0/1')))->not->toBeNull()
        ->and($v4->normalize(new EdgeEntry('0.0.0.0/0')))->toBeNull()
        ->and($both->provider())->toBe('AWS WAF')
        ->and($both->batchSize())->toBe(10_000);
});

it('reports AWS\'s errors with the secrets redacted', function () {
    $http = new ScriptedEdgeHttp(fn () => new EdgeResponse(403, (string) json_encode(['__type' => 'AccessDeniedException', 'Message' => 'key '.FakeAwsWaf::SECRET.' and token session-secret-1 refused'])));

    expectAwsFailure(fn () => awsWaf($http, sessionToken: 'session-secret-1')->read(), 'AWS WAF answered with HTTP 403: AccessDeniedException: key [redacted] and token [redacted] refused');
});

it('refuses answers it does not understand', function (EdgeResponse $answer, string $message) {
    $http = new ScriptedEdgeHttp(fn () => $answer);

    expectAwsFailure(fn () => awsWaf($http)->read(), $message);
})->with([
    'not JSON' => [new EdgeResponse(200, '<html>'), 'AWS WAF answered with HTTP 200.'],
    'error without a type' => [new EdgeResponse(500, '{"__type": 42}'), 'AWS WAF answered with HTTP 500.'],
    'error type in the header' => [new EdgeResponse(400, '', ['x-amzn-errortype' => 'WAFNonexistentItemException:http://internal']), 'AWS WAF answered with HTTP 400: WAFNonexistentItemException'],
    'no lock token' => [new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV4", "Addresses": []}}'), 'AWS WAF gave an unexpected answer: an IP set without addresses or lock token.'],
    'addresses not a list' => [new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV4", "Addresses": {"a": "1.1.1.1/32"}}, "LockToken": "t"}'), 'AWS WAF gave an unexpected answer: an IP set without addresses or lock token.'],
    'address not a string' => [new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV4", "Addresses": [42]}, "LockToken": "t"}'), 'AWS WAF gave an unexpected answer: an IP set without addresses or lock token.'],
    'wrong version' => [new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV6", "Addresses": []}, "LockToken": "t"}'), 'AWS WAF gave an unexpected answer: the ipv4 IP set is not an IPV4 set; give each address version its own set.'],
    'unreadable address' => [new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV4", "Addresses": ["nope"]}, "LockToken": "t"}'), 'AWS WAF gave an unexpected answer: an address that cannot be read.'],
]);

it('refuses an update answer without the next lock token', function () {
    $calls = 0;
    $http = new ScriptedEdgeHttp(function () use (&$calls) {
        return ++$calls === 1
            ? new EdgeResponse(200, '{"IPSet": {"IPAddressVersion": "IPV6", "Addresses": []}, "LockToken": "t"}')
            : new EdgeResponse(200, '{}');
    });

    expectAwsFailure(fn () => awsWaf($http)->apply(new EdgeSet, [new EdgeEntry('2001:db8::1')], []), 'AWS WAF gave an unexpected answer: no lock token after the update.');
});

it('reaches a GovCloud Region at its amazonaws.com endpoint', function () {
    $api = new FakeAwsWaf(region: 'us-gov-west-1');
    $list = new AwsWafIpSets($api, FakeAwsWaf::KEY, FakeAwsWaf::SECRET, 'us-gov-west-1', ipv4SetName: 'shieldon-v4', ipv4SetId: FakeAwsWaf::V4_ID);

    expect($list->read()->version('ipv4'))->toBe($api->sets[FakeAwsWaf::V4_ID]['LockToken'])
        ->and($api->requests[0]['url'])->toBe('https://wafv2.us-gov-west-1.amazonaws.com/');
});

it('refuses malformed settings without quoting a secret', function (array $args, string $key) {
    try {
        new AwsWafIpSets(new FakeAwsWaf, FakeAwsWaf::KEY, FakeAwsWaf::SECRET, ...$args);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->not->toContain(FakeAwsWaf::SECRET);

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'CloudFront elsewhere' => [['eu-west-1', AwsWafScope::CloudFront, 'a', FakeAwsWaf::V4_ID], 'aws_region'],
    'China Region' => [['cn-north-1', AwsWafScope::Regional, 'a', FakeAwsWaf::V4_ID], 'aws_region'],
    'isolated Region' => [['us-isob-east-1', AwsWafScope::Regional, 'a', FakeAwsWaf::V4_ID], 'aws_region'],
    'no set' => [['us-east-1'], 'aws_ipv4_set_name'],
    'name without id' => [['us-east-1', AwsWafScope::Regional, 'shieldon-v4'], 'aws_ipv4_set_id'],
    'id without name' => [['us-east-1', AwsWafScope::Regional, null, null, null, FakeAwsWaf::V6_ID], 'aws_ipv6_set_name'],
    'bad name' => [['us-east-1', AwsWafScope::Regional, 'shieldon bans', FakeAwsWaf::V4_ID], 'aws_ipv4_set_name'],
    'upper-case id' => [['us-east-1', AwsWafScope::Regional, 'a', strtoupper(FakeAwsWaf::V4_ID)], 'aws_ipv4_set_id'],
    'batch of zero' => [['us-east-1', AwsWafScope::Regional, 'a', FakeAwsWaf::V4_ID, null, null, null, new FrozenClock, 0], 'aws_batch_size'],
    'negative wait' => [['us-east-1', AwsWafScope::Regional, 'a', FakeAwsWaf::V4_ID, null, null, null, new FrozenClock, 10, -1], 'aws_batch_size'],
]);

it('keeps the secret key out of var_dump() and serialize()', function () {
    $list = awsWaf(new FakeAwsWaf, sessionToken: 'session-secret-1');

    ob_start();
    var_dump($list);
    $dump = (string) ob_get_clean();

    expect($dump)->not->toContain(FakeAwsWaf::SECRET)->not->toContain('session-secret-1')->toContain('[redacted]')
        ->and(fn () => serialize($list))->toThrow(LogicException::class);
});
