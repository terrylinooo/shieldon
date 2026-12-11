<?php

declare(strict_types=1);

use Shieldon\Core\Edge\EdgeEntry;
use Shieldon\Core\Edge\EdgeLog;
use Shieldon\Core\Edge\EdgeResponse;
use Shieldon\Core\Edge\EdgeSet;
use Shieldon\Core\Edge\EdgeSyncFailed;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Enums\IpFamily;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;

it('keeps an entry in canonical CIDR form with its family', function () {
    $v4 = new EdgeEntry('8.8.8.8');
    $v6 = new EdgeEntry('2606:4700:0000::0001/64');

    expect($v4->cidr)->toBe('8.8.8.8/32')
        ->and($v4->family)->toBe(IpFamily::V4)
        ->and($v4->isSingleAddress())->toBeTrue()
        ->and($v4->notation())->toBe('8.8.8.8')
        ->and($v6->cidr)->toBe('2606:4700::/64')
        ->and($v6->family)->toBe(IpFamily::V6)
        ->and($v6->notation())->toBe('2606:4700::/64')
        ->and($v6->range()->prefix())->toBe(64)
        ->and((new EdgeEntry('::ffff:8.8.4.4'))->cidr)->toBe('8.8.4.4/32');
});

it('refuses an entry that is not an address or range', function () {
    new EdgeEntry('8.8.8.300');
})->throws(InvalidArgumentException::class);

it('builds an entry from a stored ban, to the second', function () {
    $since = new DateTimeImmutable('2026-12-01 08:00:00.75 UTC');
    $entry = EdgeEntry::fromRule(Rule::deny('1.1.1.1', Reason::ManualBan, $since));

    expect($entry->cidr)->toBe('1.1.1.1/32')
        ->and($entry->reason)->toBe(Reason::ManualBan)
        ->and($entry->since?->format('Y-m-d H:i:s.u'))->toBe('2026-12-01 08:00:00.000000')
        ->and((new EdgeEntry('1.1.1.1'))->since)->toBeNull();
});

it('keeps a set of entries with their ids, versions and duplicates, and changes it in batches', function () {
    $a = new EdgeEntry('1.1.1.1');
    $b = new EdgeEntry('1.0.0.1');
    $c = new EdgeEntry('9.9.9.9');
    $set = new EdgeSet([$a, $b, new EdgeEntry('1.1.1.1/32')], ['1.1.1.1/32' => 'id-a', '5.5.5.5/32' => 'stray'], ['ipv4' => 'v1', 'ipv6' => 'w1'], ['dup-1', 'dup-2', 'dup-1']);

    expect($set->count())->toBe(2)
        ->and($set->has($a))->toBeTrue()
        ->and($set->has($c))->toBeFalse()
        ->and($set->ref($a))->toBe('id-a')
        ->and($set->ref($b))->toBeNull()
        ->and($set->version('ipv4'))->toBe('v1')
        ->and($set->version('other'))->toBeNull()
        ->and($set->duplicates())->toBe(['dup-1', 'dup-2'])
        ->and($set->withDuplicates(['dup-2'])->duplicates())->toBe(['dup-2'])
        ->and($set->withDuplicates(['dup-2'])->ref($a))->toBe('id-a')
        ->and($set->withDuplicates([])->versions)->toBe(['ipv4' => 'v1', 'ipv6' => 'w1']);

    $after = $set->with([$c], [$b]);

    expect(array_map(fn (EdgeEntry $e) => $e->cidr, $after->entries()))->toBe(['1.1.1.1/32', '9.9.9.9/32'])
        ->and($after->ref($a))->toBe('id-a')
        ->and($after->versions)->toBe(['ipv4' => 'v1', 'ipv6' => 'w1'])
        ->and($after->duplicates())->toBe([])
        ->and($after->with([], [$a], ['ipv6' => 'w2'])->versions)->toBe(['ipv6' => 'w2', 'ipv4' => 'v1'])
        ->and($after->with([], [$a])->ref($a))->toBeNull()
        ->and($set->count())->toBe(2);
});

it('reads a provider answer', function () {
    $response = new EdgeResponse(201, '{"success":true}', ['etag' => 'W/"1"']);

    expect($response->isSuccessful())->toBeTrue()
        ->and($response->json())->toBe(['success' => true])
        ->and($response->header('ETag'))->toBe('W/"1"')
        ->and($response->header('Missing'))->toBeNull()
        ->and((new EdgeResponse(199))->isSuccessful())->toBeFalse()
        ->and((new EdgeResponse(300))->isSuccessful())->toBeFalse()
        ->and((new EdgeResponse(200, 'not json'))->json())->toBeNull()
        ->and((new EdgeResponse(200, '"text"'))->json())->toBeNull();
});

it('words failures without the secrets', function () {
    expect(EdgeSyncFailed::invalidRequest('Cloudflare')->getMessage())->toBe('Cloudflare: the request could not be built; check the settings.')
        ->and(EdgeSyncFailed::unreachable('Cloudflare')->getMessage())->toBe('Cloudflare could not be reached.')
        ->and(EdgeSyncFailed::unreachable('Cloudflare', 'network error')->getMessage())->toBe('Cloudflare could not be reached (network error).')
        ->and(EdgeSyncFailed::refused('Cloudflare', 502)->getMessage())->toBe('Cloudflare answered with HTTP 502.')
        ->and(EdgeSyncFailed::refused('Cloudflare', 400, "bad token tok-123\nin tok-1234", ['tok-123', '', 'tok-1234'])->getMessage())
        ->toBe('Cloudflare answered with HTTP 400: bad token [redacted] in [redacted]')
        ->and(EdgeSyncFailed::unexpected('Cloudflare', 'no items')->getMessage())->toBe('Cloudflare gave an unexpected answer: no items.')
        ->and(EdgeSyncFailed::operationFailed('Cloudflare')->getMessage())->toBe('Cloudflare could not apply the change.')
        ->and(EdgeSyncFailed::operationFailed('Cloudflare', 'quota exceeded for s3cr3t', ['s3cr3t'])->getMessage())->toBe('Cloudflare could not apply the change: quota exceeded for [redacted]')
        ->and(EdgeSyncFailed::stillPending('Cloudflare', 120)->getMessage())->toBe('Cloudflare was still applying the change after about 120 seconds; the next run picks up where it stands.')
        ->and(EdgeSyncFailed::unreachable('Cloudflare')->provider)->toBe('Cloudflare')
        ->and(mb_strlen(EdgeSyncFailed::refused('X', 400, str_repeat('a', 1000))->getMessage()))->toBe(strlen('X answered with HTTP 400: ') + EdgeSyncFailed::MAX_DETAIL);
});

it('describes only its own exceptions in full', function () {
    expect(EdgeLog::describe(EdgeSyncFailed::unreachable('Cloudflare')))->toBe('Cloudflare could not be reached.')
        ->and(EdgeLog::describe(new InvalidEdgeSetting('Bad cap.', 'max_entries')))->toBe('Bad cap.')
        ->and(EdgeLog::describe(new RuntimeException('https://user:pass@db/')))->toBe('RuntimeException')
        ->and(EdgeLog::describe(new class('secret') extends RuntimeException {}))->toBe('an exception')
        ->and((new InvalidEdgeSetting('x', 'max_entries'))->key)->toBe('max_entries');
});

it('reports to a closure, or to the error log, and survives a closure that fails', function () {
    $seen = [];
    EdgeLog::report(function (Throwable $e, string $source) use (&$seen) {
        $seen[] = [$e->getMessage(), $source];
    }, new InvalidEdgeSetting('Bad id.'), 'cloudflare', 'set up cloudflare');

    expect($seen)->toBe([['Bad id.', 'cloudflare']]);

    $log = tempnam(sys_get_temp_dir(), 'edge');
    $previous = ini_set('error_log', $log);

    try {
        EdgeLog::report(null, new RuntimeException('secret'), 'cloudflare', 'set up cloudflare');
        EdgeLog::report(fn () => throw new RuntimeException('secret'), new RuntimeException('secret'), 'cloudflare', 'set up cloudflare');
    } finally {
        ini_set('error_log', (string) $previous);
    }

    $written = (string) file_get_contents($log);
    unlink($log);

    expect($written)->toContain('Shieldon could not set up cloudflare: RuntimeException')
        ->toContain('Shieldon could not set up cloudflare, and the report closure failed too.')
        ->not->toContain('secret');
});
