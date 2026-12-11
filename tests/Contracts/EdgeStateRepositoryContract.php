<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;

/**
 * The EdgeStateRepository contract, run against every implementation.
 *
 * The calling test sets $this->edgeState (the EdgeStateRepository).
 */
function edgeStateRepositoryContract(): void
{
    it('starts empty', function () {
        expect($this->edgeState->syncs())->toBe([])
            ->and($this->edgeState->holders(['192.0.2.1/32']))->toBe([]);
    });

    it('keeps the last run of each provider, by name', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, added: 9, held: []), $at);
        $this->edgeState->record(new EdgeSyncResult(
            'cloudflare', 'Cloudflare', false, added: 2, removed: 1, unchanged: 40, excluded: ['reserved' => 1, 'allowed' => 2],
            overCap: 3, duplicates: 4, held: ['198.51.100.7/32', '2001:db8::/48'],
        ), $at->modify('+60 seconds'));
        $this->edgeState->record(new EdgeSyncResult('aws', 'AWS WAF', false, error: 'AWS WAF could not be reached.'), $at);

        expect($this->edgeState->syncs())->toEqual([
            new EdgeSyncRecord('aws', 'AWS WAF', $at, error: 'AWS WAF could not be reached.'),
            new EdgeSyncRecord('cloudflare', 'Cloudflare', $at->modify('+60 seconds'), 2, 1, 40, 4, ['allowed' => 2, 'reserved' => 1], 3, null, 2),
        ]);
    });

    it('does not record a dry run', function () {
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', true, held: ['198.51.100.7/32']), Timestamp::at(1));

        expect($this->edgeState->syncs())->toBe([])
            ->and($this->edgeState->holders(['198.51.100.7/32']))->toBe([]);
    });

    it('tells which providers hold each entry', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.7/32', '203.0.113.0/24']), $at);
        $this->edgeState->record(new EdgeSyncResult('aws', 'AWS WAF', false, held: ['198.51.100.7/32']), $at);

        expect($this->edgeState->holders(['203.0.113.0/24', '198.51.100.7/32', '192.0.2.1/32', '198.51.100.7/32']))->toBe([
            '198.51.100.7/32' => ['aws', 'cloudflare'],
            '203.0.113.0/24' => ['cloudflare'],
        ])->and($this->edgeState->holders([]))->toBe([]);
    });

    it('replaces the entries a provider holds with those of its last run', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.7/32', '198.51.100.8/32']), $at);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.8/32', '198.51.100.9/32']), $at);

        expect($this->edgeState->holders(['198.51.100.7/32', '198.51.100.8/32', '198.51.100.9/32']))->toBe([
            '198.51.100.8/32' => ['cloudflare'],
            '198.51.100.9/32' => ['cloudflare'],
        ]);
    });

    it('keeps the entries known before when a run could not read the list', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.7/32']), $at);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, error: 'down'), $at);

        expect($this->edgeState->holders(['198.51.100.7/32']))->toBe(['198.51.100.7/32' => ['cloudflare']])
            ->and($this->edgeState->syncs()[0]->held)->toBeNull()
            ->and($this->edgeState->syncs()[0]->succeeded())->toBeFalse();
    });

    it('holds more entries than one statement takes', function () {
        $held = array_map(fn (int $i): string => sprintf('198.51.%d.%d/32', intdiv($i, 250), $i % 250), range(0, 1199));
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: $held), Timestamp::at(1));

        expect($this->edgeState->holders($held))->toHaveCount(1200)
            ->and($this->edgeState->syncs()[0]->held)->toBe(1200);

        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: array_slice($held, 600)), Timestamp::at(2));

        expect($this->edgeState->holders($held))->toHaveCount(600);
    });

    it('pages through the entries a provider holds, with a search', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.9/32', '198.51.100.7/32', '198.51.100.8/32', '2001:db8::/48']), $at);
        $this->edgeState->record(new EdgeSyncResult('aws', 'AWS WAF', false, held: ['198.51.100.7/32']), $at);

        expect($this->edgeState->entries('cloudflare'))->toBe(['198.51.100.7/32', '198.51.100.8/32', '198.51.100.9/32', '2001:db8::/48'])
            ->and($this->edgeState->countEntries('cloudflare'))->toBe(4)
            ->and($this->edgeState->entries('cloudflare', '', 2, 1))->toBe(['198.51.100.8/32', '198.51.100.9/32'])
            ->and($this->edgeState->entries('cloudflare', ' 198.51 ', 2))->toBe(['198.51.100.7/32', '198.51.100.8/32'])
            ->and($this->edgeState->countEntries('cloudflare', '198.51'))->toBe(3)
            ->and($this->edgeState->entries('cloudflare', '2001:DB8'))->toBe(['2001:db8::/48'])
            ->and($this->edgeState->entries('cloudflare', ' 2001:0DB8:0:0:: '))->toBe(['2001:db8::/48'])
            ->and($this->edgeState->entries('cloudflare', '%'))->toBe([])
            ->and($this->edgeState->countEntries('cloudflare', '_'))->toBe(0)
            ->and($this->edgeState->entries('aws'))->toBe(['198.51.100.7/32'])
            ->and($this->edgeState->entries('google'))->toBe([])
            ->and($this->edgeState->countEntries('google'))->toBe(0);
    });

    it('forgets the providers no longer configured', function () {
        $at = Timestamp::at(1_700_000_000);
        $this->edgeState->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, held: ['198.51.100.7/32']), $at);
        $this->edgeState->record(new EdgeSyncResult('aws', 'AWS WAF', false, held: ['198.51.100.7/32']), $at);

        $this->edgeState->keepOnly(['aws', 'google']);

        expect(array_map(fn (EdgeSyncRecord $record): string => $record->name, $this->edgeState->syncs()))->toBe(['aws'])
            ->and($this->edgeState->holders(['198.51.100.7/32']))->toBe(['198.51.100.7/32' => ['aws']]);

        $this->edgeState->keepOnly([]);

        expect($this->edgeState->syncs())->toBe([])
            ->and($this->edgeState->holders(['198.51.100.7/32']))->toBe([]);
    });

    it('refuses a name it cannot keep', function (string $name) {
        $this->edgeState->record(new EdgeSyncResult($name, 'Cloudflare', false), Timestamp::at(1));
    })->throws(InvalidArgumentException::class)->with(['', str_repeat('n', 65)]);
}
