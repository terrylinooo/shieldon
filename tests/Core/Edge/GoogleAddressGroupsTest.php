<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\GoogleAddressGroups;
use Shieldon\Core\Edge\GoogleServiceAccount;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryRuleRepository;
use Shieldon\Tests\Core\Fakes\FakeGoogleCloud;
use Shieldon\Tests\Core\Fakes\ScriptedEdgeHttp;

function cloudArmor(EdgeHttp $http, array &$pauses = [], ?FrozenClock $clock = null, bool $ipv6 = true, int $maxPolls = 120): GoogleAddressGroups
{
    return new GoogleAddressGroups(
        $http,
        new GoogleServiceAccount(FakeGoogleCloud::serviceAccountKey()),
        'shieldon-v4',
        $ipv6 ? 'shieldon-v6' : null,
        clock: $clock ?? new FrozenClock(1_765_000_000),
        maxPolls: $maxPolls,
        pause: function (int $millis) use (&$pauses) {
            $pauses[] = $millis;
        },
    );
}

function expectGoogleFailure(Closure $run, string $message): void
{
    try {
        $run();
    } catch (EdgeSyncFailed $e) {
        expect($e->getMessage())->toBe($message)->not->toContain(FakeGoogleCloud::TOKEN)
            ->and($e->provider)->toBe('Google Cloud Armor');

        return;
    }

    throw new LogicException('Nothing was thrown.');
}

it('signs in with a JWT the account\'s key signs, and keeps the token until it is about to expire', function () {
    $api = new FakeGoogleCloud;
    $clock = new FrozenClock(1_765_000_000);
    $groups = cloudArmor($api, clock: $clock);

    $groups->read();
    $groups->read();

    expect($api->signIns())->toBe(1)
        ->and($api->assertions[0])->toBe([
            'iss' => FakeGoogleCloud::EMAIL,
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => 1_765_000_000,
            'exp' => 1_765_003_600,
        ])
        ->and($api->requests[0]['url'])->toBe('https://oauth2.googleapis.com/token')
        ->and($api->requests[0]['headers']['Content-Type'])->toBe('application/x-www-form-urlencoded')
        ->and($api->requests[1]['headers']['Authorization'])->toBe('Bearer '.FakeGoogleCloud::TOKEN);

    $clock->advance(3599 - 61);
    $groups->read();

    expect($api->signIns())->toBe(1);

    $clock->advance(1);
    $groups->read();

    expect($api->signIns())->toBe(2)
        ->and($api->assertions[1]['iat'])->toBe(1_765_003_539);
});

it('reads both address groups', function () {
    $api = new FakeGoogleCloud;
    $api->groups['shieldon-v4']['items'] = ['192.0.2.44', '198.51.100.0/24', '192.0.2.44/32'];
    $api->groups['shieldon-v6']['items'] = ['2001:db8::/48'];

    $set = cloudArmor($api)->read();

    expect(array_map(fn (EdgeEntry $e) => $e->cidr, $set->entries()))->toBe(['192.0.2.44/32', '198.51.100.0/24', '2001:db8::/48'])
        ->and($set->ref(new EdgeEntry('192.0.2.44')))->toBe('192.0.2.44')
        ->and($set->duplicates())->toBe(['ipv4 192.0.2.44/32'])
        ->and($api->calls())->toBe([
            'GET projects/acme-prod/locations/global/addressGroups/shieldon-v4',
            'GET projects/acme-prod/locations/global/addressGroups/shieldon-v6',
        ]);
});

it('removes items as Google holds them and adds the new ones, waiting for each operation', function () {
    $api = new FakeGoogleCloud;
    $api->groups['shieldon-v4']['items'] = ['192.0.2.44/32', '198.51.100.0/24', '192.0.2.44'];
    $pauses = [];
    $groups = cloudArmor($api, $pauses);
    $current = $groups->read();

    $after = $groups->apply($current, [new EdgeEntry('203.0.113.9', Reason::ManualBan), new EdgeEntry('2001:db8::/48')], [new EdgeEntry('198.51.100.0/24'), new EdgeEntry('203.0.113.200')]);
    $group = 'projects/acme-prod/locations/global/addressGroups/';
    $operation = 'projects/acme-prod/locations/global/operations/operation-';

    expect($api->groups['shieldon-v4']['items'])->toBe(['192.0.2.44/32', '203.0.113.9'])
        ->and($api->groups['shieldon-v6']['items'])->toBe(['2001:db8::/48'])
        ->and(array_slice($api->calls(), 2))->toBe([
            'POST '.$group.'shieldon-v4:removeItems',
            'GET '.$operation.'1',
            'POST '.$group.'shieldon-v4:addItems',
            'GET '.$operation.'2',
            'POST '.$group.'shieldon-v6:addItems',
            'GET '.$operation.'3',
        ])
        ->and(json_decode($api->requests[3]['body'], true))->toBe(['items' => ['192.0.2.44', '198.51.100.0/24', '203.0.113.200']])
        ->and($api->requests[3]['headers']['Content-Type'])->toBe('application/json')
        ->and($pauses)->toBe([1000, 1000, 1000])
        ->and(array_map(fn (EdgeEntry $e) => $e->cidr, $after->entries()))->toBe(['192.0.2.44/32', '203.0.113.9/32', '2001:db8::/48'])
        ->and($after->duplicates())->toBe([]);
});

it('does not poll an operation that is done at once, nor call for an empty batch', function () {
    $api = new FakeGoogleCloud;
    $api->pendingPolls = 0;
    $pauses = [];
    $groups = cloudArmor($api, $pauses);

    $groups->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);
    $groups->apply(new EdgeSet, [], []);

    expect($api->calls())->toBe(['POST projects/acme-prod/locations/global/addressGroups/shieldon-v4:addItems'])
        ->and($pauses)->toBe([]);
});

it('reports an operation that failed or is still running', function () {
    $api = new FakeGoogleCloud;
    $api->failWith = 'Address group capacity exceeded.';

    expectGoogleFailure(fn () => cloudArmor($api)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Google Cloud Armor could not apply the change: Address group capacity exceeded.');

    $api->failWith = null;
    $api->pendingPolls = 10;

    expectGoogleFailure(fn () => cloudArmor($api, maxPolls: 3)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Google Cloud Armor was still applying the change after about 3 seconds; the next run picks up where it stands.');
});

it('reports an operation error without a message', function () {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'oauth2')
        ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}')
        : new EdgeResponse(200, '{"name": "projects/p1234/locations/global/operations/op-1", "done": true, "error": {"code": 13}}'));

    expectGoogleFailure(fn () => cloudArmor($http)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Google Cloud Armor could not apply the change.');
});

it('syncs the address groups with the site\'s permanent bans, end to end', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $rules->save(Rule::deny('2606:4700::1', Reason::ManualBan, $clock->now()));
    $api = new FakeGoogleCloud;
    $api->pendingPolls = 0;
    $api->groups['shieldon-v4']['items'] = ['3.3.3.3'];
    $sync = new EdgeSync(new DesiredBlocklist($rules), ['google' => cloudArmor($api)]);

    expect($sync->run(dryRun: true)['google']->summary())->toBe('google (Google Cloud Armor): dry run, would add 2 and remove 1, 0 unchanged')
        ->and($sync->run()['google']->summary())->toBe('google (Google Cloud Armor): 2 added, 1 removed, 0 unchanged')
        ->and($api->groups['shieldon-v4']['items'])->toBe(['1.1.1.1'])
        ->and($api->groups['shieldon-v6']['items'])->toBe(['2606:4700::1'])
        ->and($sync->run()['google']->summary())->toBe('google (Google Cloud Armor): 0 added, 0 removed, 2 unchanged');
});

it('removes a hand-made IPv4-mapped item from the IPv6 group it is in, and adds the IPv4 ban', function () {
    $clock = new FrozenClock(1_765_000_000);
    $rules = new InMemoryRuleRepository($clock);
    $rules->save(Rule::deny('1.1.1.1', Reason::ManualBan, $clock->now()));
    $api = new FakeGoogleCloud;
    $api->pendingPolls = 0;
    $api->groups['shieldon-v6']['items'] = ['::ffff:1.1.1.1'];
    $groups = cloudArmor($api);

    expect($groups->read()->entries())->toBe([])
        ->and($groups->read()->duplicates())->toBe(['ipv6 ::ffff:1.1.1.1']);

    $sync = new EdgeSync(new DesiredBlocklist($rules), ['google' => $groups]);

    expect($sync->run()['google']->summary())->toBe('google (Google Cloud Armor): 1 added, 1 removed, 0 unchanged; 1 duplicate items')
        ->and($api->groups['shieldon-v4']['items'])->toBe(['1.1.1.1'])
        ->and($api->groups['shieldon-v6']['items'])->toBe([])
        ->and($groups->read()->duplicates())->toBe([]);
});

it('holds the versions it has a group for', function () {
    $groups = cloudArmor(new FakeGoogleCloud, ipv6: false);

    expect($groups->normalize(new EdgeEntry('2001:db8::1')))->toBeNull()
        ->and($groups->normalize(new EdgeEntry('1.1.1.1')))->not->toBeNull()
        ->and($groups->provider())->toBe('Google Cloud Armor')
        ->and($groups->batchSize())->toBe(1000)
        ->and($groups->projectId)->toBe('acme-prod');
});

it('reports Google\'s errors with the token redacted', function () {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'oauth2')
        ? new EdgeResponse(200, '{"access_token": "'.FakeGoogleCloud::TOKEN.'", "expires_in": 3600}')
        : FakeGoogleCloud::error(403, 'PERMISSION_DENIED', 'Permission \'networksecurity.addressGroups.get\' denied for '.FakeGoogleCloud::TOKEN));

    expectGoogleFailure(fn () => cloudArmor($http)->read(), 'Google Cloud Armor answered with HTTP 403: PERMISSION_DENIED: Permission \'networksecurity.addressGroups.get\' denied for [redacted]');
});

it('reports a sign-in Google refuses', function (EdgeResponse $answer, string $message) {
    $http = new ScriptedEdgeHttp(fn () => $answer);

    expectGoogleFailure(fn () => cloudArmor($http)->read(), $message);
})->with([
    'invalid grant' => [new EdgeResponse(400, '{"error": "invalid_grant", "error_description": "Invalid JWT Signature."}'), 'Google Cloud Armor could not sign in (HTTP 400): invalid_grant: Invalid JWT Signature.'],
    'error only' => [new EdgeResponse(401, '{"error": "invalid_client"}'), 'Google Cloud Armor could not sign in (HTTP 401): invalid_client'],
    'HTML' => [new EdgeResponse(502, '<html>'), 'Google Cloud Armor could not sign in (HTTP 502).'],
    'no token' => [new EdgeResponse(200, '{"token_type": "Bearer"}'), 'Google Cloud Armor gave an unexpected answer: no access token from the sign-in.'],
    'no expiry' => [new EdgeResponse(200, '{"access_token": "t"}'), 'Google Cloud Armor gave an unexpected answer: no access token from the sign-in.'],
    'token with a space' => [new EdgeResponse(200, '{"access_token": "a b", "expires_in": 60}'), 'Google Cloud Armor gave an unexpected answer: no access token from the sign-in.'],
]);

it('takes an expiry sent as a numeric string', function () {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'oauth2')
        ? new EdgeResponse(200, '{"access_token": "t", "expires_in": "3600"}')
        : new EdgeResponse(200, '{"type": "IPV4"}'));

    expect(cloudArmor($http, ipv6: false)->read()->count())->toBe(0);
});

it('refuses answers it does not understand', function (EdgeResponse $answer, string $message) {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'oauth2')
        ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}')
        : $answer);

    expectGoogleFailure(fn () => cloudArmor($http)->read(), $message);
})->with([
    'not JSON' => [new EdgeResponse(200, 'oops'), 'Google Cloud Armor answered with HTTP 200.'],
    'wrong type' => [new EdgeResponse(200, '{"type": "IPV6"}'), 'Google Cloud Armor gave an unexpected answer: the ipv4 address group "shieldon-v4" is not of type IPV4; give each address version its own group.'],
    'items not a list' => [new EdgeResponse(200, '{"type": "IPV4", "items": "1.1.1.1"}'), 'Google Cloud Armor gave an unexpected answer: the address group items are not a list.'],
    'unreadable item' => [new EdgeResponse(200, '{"type": "IPV4", "items": ["nope"]}'), 'Google Cloud Armor gave an unexpected answer: an item that cannot be read.'],
]);

it('refuses a change without a usable operation name', function (string $answer) {
    $http = new ScriptedEdgeHttp(fn (string $method, string $url) => str_contains($url, 'oauth2')
        ? new EdgeResponse(200, '{"access_token": "t", "expires_in": 3600}')
        : new EdgeResponse(200, $answer));

    expectGoogleFailure(fn () => cloudArmor($http)->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []), 'Google Cloud Armor gave an unexpected answer: no operation name for the change.');
})->with([
    'none' => ['{}'],
    'another host' => ['{"name": "https://evil.example/x"}'],
    'a path' => ['{"name": "projects/p/locations/global/operations/../../addressGroups/x"}'],
]);

it('waits with usleep by default and takes the project from the settings', function () {
    $api = new FakeGoogleCloud;
    $groups = new GoogleAddressGroups($api, new GoogleServiceAccount(FakeGoogleCloud::serviceAccountKey(null)), 'shieldon-v4', projectId: 'acme-prod', pollMillis: 1);

    $groups->apply(new EdgeSet, [new EdgeEntry('203.0.113.9')], []);

    expect($api->groups['shieldon-v4']['items'])->toBe(['203.0.113.9']);
});

it('refuses malformed settings', function (array $args, string $key) {
    try {
        new GoogleAddressGroups(new FakeGoogleCloud, new GoogleServiceAccount(FakeGoogleCloud::serviceAccountKey(array_key_exists('key', $args) ? $args['key'] : FakeGoogleCloud::PROJECT)), ...array_diff_key($args, ['key' => true]));
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key);

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'no project' => [['key' => null, 'ipv4Group' => 'a'], 'google_project_id'],
    'bad project' => [['ipv4Group' => 'a', 'projectId' => 'Acme Prod'], 'google_project_id'],
    'bad location' => [['ipv4Group' => 'a', 'location' => 'Global/x'], 'google_location'],
    'no group' => [[], 'google_ipv4_group'],
    'bad group' => [['ipv6Group' => 'a/b'], 'google_ipv6_group'],
    'batch too large' => [['ipv4Group' => 'a', 'batchSize' => 20_001], 'google_batch_size'],
    'no polls' => [['ipv4Group' => 'a', 'maxPolls' => 0], 'google_batch_size'],
]);

it('refuses a key that is not a service account\'s, without quoting it', function (string $json) {
    try {
        new GoogleServiceAccount($json);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe('google_credentials')->and($e->getMessage())->not->toContain('PRIVATE');

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'not JSON' => ['-----BEGIN PRIVATE KEY-----'],
    'a user key' => ['{"type": "authorized_user", "client_email": "a@b", "private_key": "x"}'],
    'no email' => ['{"type": "service_account", "private_key": "x"}'],
    'unreadable key' => ['{"type": "service_account", "client_email": "a@b.c", "private_key": "-----BEGIN PRIVATE KEY-----\nnope\n-----END PRIVATE KEY-----"}'],
]);

it('keeps the private key and the token out of var_dump() and serialize()', function () {
    $api = new FakeGoogleCloud;
    $account = new GoogleServiceAccount(FakeGoogleCloud::serviceAccountKey());
    $account->accessToken($api, new FrozenClock(1_765_000_000));

    ob_start();
    var_dump($account);
    $dump = (string) ob_get_clean();

    expect($dump)->not->toContain('PRIVATE KEY')->not->toContain(FakeGoogleCloud::TOKEN)->toContain('[redacted]')
        ->and(fn () => serialize($account))->toThrow(LogicException::class);
});
