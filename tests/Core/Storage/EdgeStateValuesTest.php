<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Storage\EdgeStateValues;

it('encodes the exclusions sorted, and reads back only counts by name', function () {
    expect(EdgeStateValues::encodeExcluded(['reserved' => 1, 'allowed' => 2]))->toBe('{"allowed":2,"reserved":1}')
        ->and(EdgeStateValues::encodeExcluded([]))->toBe('{}')
        ->and(EdgeStateValues::decodeExcluded('{"allowed":2,"0":3,"odd":"x"}'))->toBe(['allowed' => 2])
        ->and(EdgeStateValues::decodeExcluded('{"cut off'))->toBe([])
        ->and(EdgeStateValues::decodeExcluded('7'))->toBe([]);
});

it('trims and lowers a search, writes a whole address the canonical way, and refuses other characters', function () {
    expect(EdgeStateValues::search(' 198.51 '))->toBe('198.51')
        ->and(EdgeStateValues::search('2001:0DB8::1'))->toBe('2001:db8::1')
        ->and(EdgeStateValues::search('::ffff:198.51.100.7'))->toBe('198.51.100.7')
        ->and(EdgeStateValues::search('2001:DB8'))->toBe('2001:db8')
        ->and(EdgeStateValues::search('1%'))->toBeNull();
});

it('works out what to delete and insert', function () {
    expect(EdgeStateValues::diff(['a', 'b'], ['b', 'c']))->toBe([['a'], ['c']]);
});

it('builds a record from a result, to the second', function () {
    $record = EdgeSyncRecord::fromResult(
        new EdgeSyncResult('main', 'Fake', false, added: 1, held: ['1.1.1.1/32']),
        new DateTimeImmutable('@1700000000.75'),
    );

    expect($record->syncedAt)->toEqual(Timestamp::at(1_700_000_000))
        ->and($record->held)->toBe(1)
        ->and($record->succeeded())->toBeTrue();
});
