<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\CloudflareIpList;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Core\Fakes\ScriptedEdgeHttp;

function cloudflare(EdgeHttp $http, array &$pauses = [], int $batchSize = 1000, int $maxPolls = 120): CloudflareIpList
{
    return new CloudflareIpList(
        $http,
        FakeCloudflare::ACCOUNT,
        FakeCloudflare::LIST,
        FakeCloudflare::TOKEN,
        batchSize: $batchSize,
        maxPolls: $maxPolls,
        pause: function (int $millis) use (&$pauses) {
            $pauses[] = $millis;
        },
    );
}

/**
 * Expects $run to throw an EdgeSyncFailed with $message, without the token.
 */
function expectEdgeFailure(Closure $run, string $message): void
{
    try {
        $run();
    } catch (EdgeSyncFailed $e) {
        expect($e->getMessage())->toBe($message)->not->toContain(FakeCloudflare::TOKEN)
            ->and($e->provider)->toBe('Cloudflare');

        return;
    }

    throw new LogicException('Nothing was thrown.');
}

it('reads every page of the list, at most 500 items a page', function () {
    $api = new FakeCloudflare;
    $api->seed(array_map(fn (int $i) => long2ip(0x08000000 + $i), range(1, 1100)));
    $api->seed(['2606:4700:0000::0001', '9.9.9.0/24']);

    $set = cloudflare($api)->read();

    expect($set->count())->toBe(1102)
        ->and($set->has(new EdgeEntry('2606:4700::1')))->toBeTrue()
        ->and($set->ref(new EdgeEntry('9.9.9.0/24')))->toBe(md5('9.9.9.0/24'))
        ->and(array_map(fn (array $r) => parse_url($r['url'], PHP_URL_QUERY), $api->requests))
        ->toBe(['per_page=500', 'per_page=500&cursor=500', 'per_page=500&cursor=1000'])
        ->and($api->requests[0]['headers'])->toBe(['Authorization' => 'Bearer '.FakeCloudflare::TOKEN, 'Accept' => 'application/json'])
        ->and($api->requests[0]['body'])->toBe('');
});

it('removes the items Cloudflare holds twice for one entry, so a hand edit converges', function () {
    $api = new FakeCloudflare;
    $api->pendingPolls = 0;
    $api->seed(['8.8.8.8', '::ffff:8.8.8.8', '2606:4700::/64', '2606:4700::1/64']);
    $list = cloudflare($api);

    $set = $list->read();

    expect($set->count())->toBe(2)
        ->and($set->ref(new EdgeEntry('8.8.8.8')))->toBe(md5('8.8.8.8'))
        ->and($set->duplicates())->toBe([md5('::ffff:8.8.8.8'), md5('2606:4700::1/64')]);

    $after = $list->apply($set, [], []);

    expect($api->ips())->toBe(['8.8.8.8', '2606:4700::/64'])
        ->and(json_decode($api->requests[1]['body'], true))->toBe(['items' => [['id' => md5('::ffff:8.8.8.8')], ['id' => md5('2606:4700::1/64')]]])
        ->and($after->duplicates())->toBe([]);
});

it('removes by id and adds with a comment, waiting for each bulk operation', function () {
    $api = new FakeCloudflare;
    $api->seed(['7.7.7.7', '6.6.6.6']);
    $pauses = [];
    $list = cloudflare($api, $pauses);
    $current = $list->read();
    $since = new DateTimeImmutable('2026-12-01 16:00:00', new DateTimeZone('Asia/Taipei'));

    $after = $list->apply(
        $current,
        [new EdgeEntry('1.1.1.1', Reason::ManualBan, $since), new EdgeEntry('2606:4700::/48')],
        [new EdgeEntry('7.7.7.7'), new EdgeEntry('5.5.5.5')],
    );

    $list = '/accounts/'.FakeCloudflare::ACCOUNT.'/rules/lists/'.FakeCloudflare::LIST.'/items';
    $operations = '/accounts/'.FakeCloudflare::ACCOUNT.'/rules/lists/bulk_operations/';

    expect($api->ips())->toBe(['6.6.6.6', '1.1.1.1', '2606:4700::/48'])
        ->and($api->items[md5('1.1.1.1')]['comment'])->toBe('Shieldon: manual_ban since 2026-12-01T08:00:00Z')
        ->and($api->items[md5('2606:4700::/48')]['comment'])->toBe('Shieldon')
        ->and($api->calls())->toBe([
            'GET '.$list,
            'DELETE '.$list,
            'GET '.$operations.sprintf('%032x', 1),
            'GET '.$operations.sprintf('%032x', 1),
            'POST '.$list,
            'GET '.$operations.sprintf('%032x', 2),
            'GET '.$operations.sprintf('%032x', 2),
        ])
        ->and(json_decode($api->requests[1]['body'], true))->toBe(['items' => [['id' => md5('7.7.7.7')]]])
        ->and($api->requests[1]['headers']['Content-Type'])->toBe('application/json')
        ->and($pauses)->toBe([1000, 1000])
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $after->entries()))->toBe(['6.6.6.6/32', '1.1.1.1/32', '2606:4700::/48']);
});

it('sends nothing for an empty batch or entries it holds no id for', function () {
    $api = new FakeCloudflare;
    $list = cloudflare($api);

    $after = $list->apply(new EdgeSet, [], [new EdgeEntry('7.7.7.7')]);

    expect($api->requests)->toBe([])->and($after->count())->toBe(0);
});

it('syncs a list with the site\'s permanent bans, end to end', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $rules->save(Rule::deny('2.2.2.2', Reason::SecondlyLimit, $clock->now()->modify('-1 hour')));
    $api = new FakeCloudflare;
    $api->pendingPolls = 0;
    $api->seed(['2.2.2.2', '3.3.3.3']);
    $sync = new EdgeSync(new DesiredBlocklist($rules), ['cloudflare' => cloudflare($api)]);

    $dry = $sync->run(dryRun: true)['cloudflare'];
    $requests = count($api->requests);

    expect($dry->summary())->toBe('cloudflare (Cloudflare): dry run, would add 1 and remove 1, 1 unchanged')
        ->and($api->ips())->toBe(['2.2.2.2', '3.3.3.3'])
        ->and(array_unique(array_map(fn (array $r) => $r['method'], $api->requests)))->toBe(['GET']);

    $result = $sync->run()['cloudflare'];

    expect($result->summary())->toBe('cloudflare (Cloudflare): 1 added, 1 removed, 1 unchanged')
        ->and($api->ips())->toBe(['2.2.2.2', '1.1.1.1'])
        ->and(count($api->requests))->toBeGreaterThan($requests);

    $rules->delete('1.1.1.1');

    expect($sync->run()['cloudflare']->summary())->toBe('cloudflare (Cloudflare): 0 added, 1 removed, 1 unchanged')
        ->and($api->ips())->toBe(['2.2.2.2']);
});

it('reports Cloudflare\'s errors with the token redacted', function () {
    $http = new ScriptedEdgeHttp(fn () => FakeCloudflare::error(400, 10021, 'token '.FakeCloudflare::TOKEN.' is not valid'));

    expectEdgeFailure(fn () => cloudflare($http)->read(), 'Cloudflare answered with HTTP 400: 10021 token [redacted] is not valid');
});

it('reports a refused token', function () {
    $list = new CloudflareIpList(new FakeCloudflare, FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, 'wrong-token');

    expectEdgeFailure(fn () => $list->read(), 'Cloudflare answered with HTTP 403: 10000 Authentication error');
});

it('refuses answers that are not a successful API result', function (EdgeResponse $answer, string $message) {
    $http = new ScriptedEdgeHttp(fn () => $answer);

    expectEdgeFailure(fn () => cloudflare($http)->read(), $message);
})->with([
    'HTML error page' => [new EdgeResponse(502, '<html>Bad gateway</html>'), 'Cloudflare answered with HTTP 502.'],
    '200 without success' => [new EdgeResponse(200, '{"success":false,"errors":[{"message":"no code"},"junk",{"code":1}]}'), 'Cloudflare answered with HTTP 200: no code'],
    'errors not a list' => [new EdgeResponse(200, '{"success":false,"errors":"bad"}'), 'Cloudflare answered with HTTP 200.'],
    'no result' => [new EdgeResponse(200, '{"success":true,"result":null}'), 'Cloudflare gave an unexpected answer: the list items are missing.'],
    'not an IP item' => [FakeCloudflare::ok([['id' => md5('a'), 'asn' => 13335]]), 'Cloudflare gave an unexpected answer: an item without an IP address; the list must be an IP list of its own.'],
    'item not an object' => [FakeCloudflare::ok(['8.8.8.8']), 'Cloudflare gave an unexpected answer: an item without an IP address; the list must be an IP list of its own.'],
    'unreadable IP' => [FakeCloudflare::ok([['id' => md5('a'), 'ip' => 'not-an-ip']]), 'Cloudflare gave an unexpected answer: an item whose IP address cannot be read.'],
]);

it('stops when Cloudflare hands out the same page twice', function () {
    $http = new ScriptedEdgeHttp(fn () => FakeCloudflare::ok([], ['cursors' => ['after' => 'same']]));

    expectEdgeFailure(fn () => cloudflare($http)->read(), 'Cloudflare gave an unexpected answer: the same page of the list twice.');
    expect($http->requests)->toHaveCount(2);
});

it('stops after the most pages any account can hold', function () {
    $page = 0;
    $http = new ScriptedEdgeHttp(function () use (&$page) {
        return FakeCloudflare::ok([], ['cursors' => ['after' => 'p'.++$page]]);
    });

    expectEdgeFailure(fn () => cloudflare($http)->read(), 'Cloudflare gave an unexpected answer: more than 1001 pages of list items.');
    expect($http->requests)->toHaveCount(CloudflareIpList::MAX_PAGES);
});

it('reports a bulk operation that failed, is unknown or stays pending', function (array $statuses, string $message, int $polls) {
    $answers = $statuses;
    $http = new ScriptedEdgeHttp(function (string $method) use (&$answers) {
        return $method === 'POST' ? FakeCloudflare::ok(['operation_id' => 'op-1']) : FakeCloudflare::ok(array_shift($answers) ?? ['status' => 'pending']);
    });
    $pauses = [];

    expectEdgeFailure(fn () => cloudflare($http, $pauses, maxPolls: 3)->apply(new EdgeSet, [new EdgeEntry('1.1.1.1')], []), $message);
    expect($http->requests)->toHaveCount(1 + $polls)
        ->and(end($http->requests)['url'])->toEndWith('/rules/lists/bulk_operations/op-1');
})->with([
    'failed' => [[['status' => 'running'], ['status' => 'failed', 'error' => 'quota exceeded']], 'Cloudflare could not apply the change: quota exceeded', 2],
    'failed without a reason' => [[['status' => 'failed']], 'Cloudflare could not apply the change.', 1],
    'unknown status' => [[['status' => 'paused']], 'Cloudflare gave an unexpected answer: an unknown state of the change.', 1],
    'no status' => [[[]], 'Cloudflare gave an unexpected answer: an unknown state of the change.', 1],
    'still pending' => [[], 'Cloudflare was still applying the change after about 3 seconds; the next run picks up where it stands.', 3],
]);

it('refuses a change without a usable operation id', function (array $result) {
    $http = new ScriptedEdgeHttp(fn () => FakeCloudflare::ok($result));

    expectEdgeFailure(fn () => cloudflare($http)->apply(new EdgeSet, [new EdgeEntry('1.1.1.1')], []), 'Cloudflare gave an unexpected answer: no operation id for the change.');
    expect($http->requests)->toHaveCount(1);
})->with([
    'missing' => [[]],
    'not a string' => [['operation_id' => 42]],
    'a path' => [['operation_id' => '../../lists']],
]);

it('waits with usleep by default', function () {
    $api = new FakeCloudflare;
    $list = new CloudflareIpList($api, FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN, pollMillis: 1);

    $list->apply(new EdgeSet, [new EdgeEntry('1.1.1.1')], []);

    expect($api->ips())->toBe(['1.1.1.1']);
});

it('holds the ranges a Cloudflare IP list takes', function (string $range, bool $held) {
    $list = cloudflare(new FakeCloudflare);
    $entry = new EdgeEntry($range);

    expect($list->normalize($entry))->toBe($held ? $entry : null)
        ->and($list->provider())->toBe('Cloudflare')
        ->and($list->batchSize())->toBe(1000);
})->with([
    'IPv4 address' => ['1.1.1.1', true],
    'IPv4 /8' => ['1.0.0.0/8', true],
    'IPv4 /7' => ['0.0.0.0/7', false],
    'IPv6 address' => ['2606:4700::1', true],
    'IPv6 /12' => ['2600::/12', true],
    'IPv6 /11' => ['2600::/11', false],
]);

it('refuses malformed settings without quoting the token', function (array $args, string $key) {
    try {
        new CloudflareIpList(new FakeCloudflare, ...$args);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->not->toContain('tok en');

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'account id' => [['not-an-id', FakeCloudflare::LIST, FakeCloudflare::TOKEN], 'cloudflare_account_id'],
    'upper-case list id' => [[FakeCloudflare::ACCOUNT, strtoupper(FakeCloudflare::LIST), FakeCloudflare::TOKEN], 'cloudflare_list_id'],
    'token with a space' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, 'tok en'], 'cloudflare_api_token'],
    'empty token' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, ''], 'cloudflare_api_token'],
    'batch of zero' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN, 0], 'cloudflare_batch_size'],
    'batch too large' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN, 10_001], 'cloudflare_batch_size'],
    'negative interval' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN, 10, -1], 'cloudflare_batch_size'],
    'no polls' => [[FakeCloudflare::ACCOUNT, FakeCloudflare::LIST, FakeCloudflare::TOKEN, 10, 10, 0], 'cloudflare_batch_size'],
]);

it('keeps the token out of var_dump() and serialize()', function () {
    $list = cloudflare(new FakeCloudflare);

    ob_start();
    var_dump($list);
    $dump = (string) ob_get_clean();

    expect($dump)->not->toContain(FakeCloudflare::TOKEN)->toContain('[redacted]')
        ->and(fn () => serialize($list))->toThrow(LogicException::class);
});
