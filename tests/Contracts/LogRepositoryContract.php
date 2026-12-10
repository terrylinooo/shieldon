<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;

/**
 * The LogRepository contract, run against every implementation.
 *
 * The calling test sets $this->logs (the LogRepository).
 */
function logRepositoryContract(): void
{
    $at = static fn (int $offset = 0): DateTimeImmutable => Timestamp::at(1_700_000_000 + $offset);
    $entry = static fn (string $ip, int $offset, Action $action = Action::Challenge, ?Reason $reason = Reason::MinutelyLimit): LogEntry => new LogEntry(
        $ip, $action, $reason, $at($offset), 'detail', 'GET', '/page', 'Mozilla/5.0',
    );
    $withoutIds = static fn (array $entries): array => array_map(
        static fn (LogEntry $e): array => [$e->ip, $e->occurredAt->getTimestamp(), $e->action],
        $entries,
    );

    it('reads nothing from an empty log', function () {
        expect($this->logs->query(new LogQuery))->toBe([])
            ->and($this->logs->count(new LogQuery))->toBe(0);
    });

    it('stores an entry exactly as given and assigns it an id', function () use ($at) {
        $entry = new LogEntry(
            '2001:db8::1', Action::Deny, Reason::UserAgentDenied, $at(),
            'matched "Ahrefs"', 'post', '/search?q=日本語', 'AhrefsBot/7.0 (+http://ahrefs.com/robot/)',
        );
        $this->logs->append($entry);
        $this->logs->append(new LogEntry('192.0.2.1', Action::Allow, null, $at()));

        [$second, $first] = $this->logs->query(new LogQuery);

        expect($first)->toEqual($entry->withId((int) $first->id))
            ->and($first->method)->toBe('POST')
            ->and($second->reason)->toBeNull()
            ->and($second->detail)->toBeNull()
            ->and($second->id)->toBeGreaterThan($first->id);
    });

    it('stores visitor-controlled text that is too long or not UTF-8', function () use ($at) {
        $this->logs->append(new LogEntry(
            '192.0.2.1', Action::Deny, Reason::HeaderDenied, $at(),
            str_repeat('d', 300), 'GET', '/'.str_repeat('p', 3000), "bad \xC3\x28 bytes ".str_repeat('é', 400),
        ));

        [$stored] = $this->logs->query(new LogQuery);

        expect(strlen((string) $stored->detail))->toBe(LogEntry::MAX_DETAIL)
            ->and(strlen($stored->path))->toBe(LogEntry::MAX_PATH)
            ->and(strlen($stored->userAgent))->toBeLessThanOrEqual(LogEntry::MAX_USER_AGENT)
            ->and(preg_match('//u', $stored->userAgent))->toBe(1)
            ->and($stored->userAgent)->toStartWith("bad \u{FFFD}( bytes é");
    });

    it('reads entries newest first and pages through them', function () use ($entry, $withoutIds) {
        $this->logs->append($entry('192.0.2.1', 0));
        $this->logs->append($entry('192.0.2.2', 10));
        $this->logs->append($entry('192.0.2.3', 10));
        $this->logs->append($entry('192.0.2.4', 5));

        expect($withoutIds($this->logs->query(new LogQuery)))->toBe([
            ['192.0.2.3', 1_700_000_010, Action::Challenge],
            ['192.0.2.2', 1_700_000_010, Action::Challenge],
            ['192.0.2.4', 1_700_000_005, Action::Challenge],
            ['192.0.2.1', 1_700_000_000, Action::Challenge],
        ])
            ->and($withoutIds($this->logs->query(new LogQuery(limit: 2, offset: 1))))->toBe([
                ['192.0.2.2', 1_700_000_010, Action::Challenge],
                ['192.0.2.4', 1_700_000_005, Action::Challenge],
            ])
            ->and($this->logs->count(new LogQuery(limit: 1)))->toBe(4);
    });

    it('filters by address, action, reason and time', function () use ($entry, $at, $withoutIds) {
        $this->logs->append($entry('192.0.2.1', 0));
        $this->logs->append($entry('192.0.2.1', 10, Action::Deny, Reason::IpDenied));
        $this->logs->append($entry('2001:db8::1', 20, Action::Queue, Reason::OnlineLimitReached));
        $this->logs->append($entry('192.0.2.2', 30, Action::Challenge, Reason::DailyLimit));

        $cases = [
            [new LogQuery(ip: '192.0.2.1'), [['192.0.2.1', 1_700_000_010, Action::Deny], ['192.0.2.1', 1_700_000_000, Action::Challenge]]],
            [new LogQuery(ip: '2001:DB8:0::1'), [['2001:db8::1', 1_700_000_020, Action::Queue]]],
            [new LogQuery(action: Action::Challenge), [['192.0.2.2', 1_700_000_030, Action::Challenge], ['192.0.2.1', 1_700_000_000, Action::Challenge]]],
            [new LogQuery(reason: Reason::IpDenied), [['192.0.2.1', 1_700_000_010, Action::Deny]]],
            [new LogQuery(since: $at(10), until: $at(30)), [['2001:db8::1', 1_700_000_020, Action::Queue], ['192.0.2.1', 1_700_000_010, Action::Deny]]],
            [new LogQuery(ip: '192.0.2.1', action: Action::Challenge, since: $at(1)), []],
        ];

        foreach ($cases as [$query, $expected]) {
            expect($withoutIds($this->logs->query($query)))->toBe($expected)
                ->and($this->logs->count($query))->toBe(count($expected));
        }
    });

    it('prunes entries older than a cutoff', function () use ($entry, $at, $withoutIds) {
        $this->logs->append($entry('192.0.2.1', -10));
        $this->logs->append($entry('192.0.2.2', -1));
        $this->logs->append($entry('192.0.2.3', 0));

        expect($this->logs->prune($at()))->toBe(2)
            ->and($this->logs->prune($at()))->toBe(0)
            ->and($withoutIds($this->logs->query(new LogQuery)))->toBe([['192.0.2.3', 1_700_000_000, Action::Challenge]]);
    });
}
