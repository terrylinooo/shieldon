<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;

it('keeps the address in canonical form and times to the second', function () {
    $rule = new Rule('2001:DB8:0:0::1', RuleType::Deny, Reason::ManualBan, new DateTimeImmutable('2026-01-01 10:00:00.75 +08:00'));

    expect($rule->ip)->toBe('2001:db8::1')
        ->and($rule->createdAt)->toEqual(Timestamp::at((new DateTimeImmutable('2026-01-01 02:00:00 UTC'))->getTimestamp()))
        ->and(Rule::allow('::ffff:192.0.2.1', Timestamp::at(0))->ip)->toBe('192.0.2.1');
});

it('rejects an invalid rule', function () {
    expect(fn () => Rule::allow('example.com', Timestamp::at(0)))
        ->toThrow(InvalidArgumentException::class, '"example.com" is not a valid IP address.')
        ->and(fn () => Rule::temporaryDeny('192.0.2.1', Reason::ManualBan, Timestamp::at(10), Timestamp::at(10)))
        ->toThrow(InvalidArgumentException::class, 'A rule must expire after it is created.')
        ->and(fn () => new Rule('192.0.2.1', RuleType::Deny, Reason::ManualBan, Timestamp::at(0), null, -1))
        ->toThrow(InvalidArgumentException::class, 'Attempts cannot be negative, -1 given.');
});

it('is active until the second it expires', function () {
    $rule = Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, Timestamp::at(0), Timestamp::at(60));

    expect($rule->isActiveAt(Timestamp::at(59)))->toBeTrue()
        ->and($rule->isActiveAt(Timestamp::at(60)))->toBeFalse()
        ->and($rule->secondsLeft(Timestamp::at(15)))->toBe(45)
        ->and($rule->secondsLeft(Timestamp::at(90)))->toBe(1)
        ->and(Rule::deny('192.0.2.1', Reason::ManualBan, Timestamp::at(0))->secondsLeft(Timestamp::at(5)))->toBeNull();
});

it('escalates to a permanent ban for the same reason', function () {
    $rule = new Rule('192.0.2.1', RuleType::TemporaryDeny, Reason::DailyLimit, Timestamp::at(0), Timestamp::at(60), 9, Timestamp::at(20));

    expect($rule->escalated(Timestamp::at(21)))->toEqual(
        new Rule('192.0.2.1', RuleType::Deny, Reason::DailyLimit, Timestamp::at(21), null, 0, Timestamp::at(21)),
    );
});

it('validates escalation settings', function (int $attempts, int $within, int $resetAfter) {
    new Escalation($attempts, $within, $resetAfter);
})->throws(InvalidArgumentException::class)->with([[0, 5, 1800], [10, 0, 1800], [10, 5, 0], [10, 60, 30]]);
