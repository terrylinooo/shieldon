<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;

it('records a verdict without the session id', function () {
    $visitor = new Visitor('::ffff:192.0.2.1', 'curl/8.0', sessionId: 'secret', method: 'delete', path: '/admin');
    $entry = LogEntry::fromVerdict($visitor, Verdict::deny(Reason::UserAgentDenied, 'curl'), Timestamp::at(5));

    expect($entry)
        ->ip->toBe('192.0.2.1')
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::UserAgentDenied)
        ->detail->toBe('curl')
        ->method->toBe('DELETE')
        ->path->toBe('/admin')
        ->userAgent->toBe('curl/8.0')
        ->id->toBeNull()
        ->and(serialize($entry))->not->toContain('secret');
});

it('cuts long text without splitting a character', function () {
    $entry = new LogEntry('192.0.2.1', Action::Deny, null, Timestamp::at(0), userAgent: 'a'.str_repeat('é', 400));

    expect(strlen($entry->userAgent))->toBe(511)
        ->and(preg_match('//u', $entry->userAgent))->toBe(1);
});

it('replaces invalid UTF-8 and keeps the rest of the text', function () {
    $entry = new LogEntry('192.0.2.1', Action::Deny, null, Timestamp::at(0), path: "/a&b<\xFF>\"é'");

    expect($entry->path)->toBe("/a&b<\u{FFFD}>\"é'");
});

it('rejects an invalid address', function () {
    new LogEntry('nope', Action::Deny, null, Timestamp::at(0));
})->throws(InvalidArgumentException::class);

it('validates a query', function () {
    expect(fn () => new LogQuery(ip: 'nope'))->toThrow(InvalidArgumentException::class, '"nope" is not a valid IP address.')
        ->and(fn () => new LogQuery(limit: 0))->toThrow(InvalidArgumentException::class, 'The limit must be between 1 and 1000, 0 given.')
        ->and(fn () => new LogQuery(limit: 1001))->toThrow(InvalidArgumentException::class, 'The limit must be between 1 and 1000, 1001 given.')
        ->and(fn () => new LogQuery(offset: -1))->toThrow(InvalidArgumentException::class, 'The offset cannot be negative, -1 given.');
});

it('keeps query times to the second', function () {
    $query = new LogQuery(ip: '2001:DB8::1', since: new DateTimeImmutable('@10.9'));

    expect($query->ip)->toBe('2001:db8::1')
        ->and($query->since?->getTimestamp())->toBe(10);
});
