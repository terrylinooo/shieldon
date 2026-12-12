<?php

declare(strict_types=1);

use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;

/**
 * The RuleRepository contract, run against every implementation.
 *
 * The calling test sets $this->rules (the RuleRepository) and
 * $this->clock, a FrozenClock the repository reads.
 */
function ruleRepositoryContract(): void
{
    $at = static fn (int $offset = 0): DateTimeImmutable => Timestamp::at(1_700_000_000 + $offset);

    it('finds nothing for an unknown address', function () {
        expect($this->rules->find('192.0.2.1'))->toBeNull()
            ->and($this->rules->count())->toBe(0)
            ->and($this->rules->list())->toBe([]);
    });

    it('stores and finds a rule exactly as saved', function () use ($at) {
        $rule = new Rule('2001:db8::1', RuleType::TemporaryDeny, Reason::MinutelyLimit, $at(-10), $at(3600), 3, $at(-2));
        $this->rules->save($rule);

        expect($this->rules->find('2001:db8::1'))->toEqual($rule)
            ->and($this->rules->find('2001:db8::2'))->toBeNull();
    });

    it('stores a rule that never expires', function () use ($at) {
        $rule = Rule::deny('192.0.2.1', Reason::ManualBan, $at());
        $this->rules->save($rule);
        $this->clock->advance(10 * 365 * 86400);

        expect($this->rules->find('192.0.2.1'))->toEqual($rule);
    });

    it('replaces the rule of the same address', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(), $at(60)));
        $this->rules->save($allow = Rule::allow('192.0.2.1', $at()));

        expect($this->rules->find('192.0.2.1'))->toEqual($allow)
            ->and($this->rules->count())->toBe(1);
    });

    it('treats a rule as gone from the second it expires', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(), $at(60)));
        $this->clock->advance(59);

        expect($this->rules->find('192.0.2.1'))->not->toBeNull()
            ->and($this->rules->count())->toBe(1);

        $this->clock->advance(1);

        expect($this->rules->find('192.0.2.1'))->toBeNull()
            ->and($this->rules->count())->toBe(0)
            ->and($this->rules->list())->toBe([])
            ->and($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(0);
    });

    it('deletes a rule, active or expired, and says whether there was one', function () use ($at) {
        $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $at()));
        $this->rules->save(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $at(), $at(1)));
        $this->clock->advance(5);

        expect($this->rules->delete('192.0.2.1'))->toBeTrue()
            ->and($this->rules->delete('192.0.2.2'))->toBeTrue()
            ->and($this->rules->delete('192.0.2.1'))->toBeFalse()
            ->and($this->rules->find('192.0.2.1'))->toBeNull();
    });

    it('deletes a rule only when it is of one of the given types', function () use ($at) {
        $this->rules->save(Rule::deny('192.0.2.1', Reason::ManualBan, $at()));
        $this->rules->save(Rule::allow('192.0.2.2', $at()));

        expect($this->rules->delete('192.0.2.1', RuleType::Allow))->toBeFalse()
            ->and($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Deny)
            ->and($this->rules->delete('192.0.2.2', RuleType::Deny, RuleType::TemporaryDeny))->toBeFalse()
            ->and($this->rules->find('192.0.2.2')?->type)->toBe(RuleType::Allow)
            ->and($this->rules->delete('192.0.2.1', RuleType::Deny, RuleType::TemporaryDeny))->toBeTrue()
            ->and($this->rules->delete('192.0.2.2', RuleType::Allow))->toBeTrue()
            ->and($this->rules->count())->toBe(0);
    });

    it('counts attempts made in quick succession', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(), $at(3600)));

        // The first attempt is measured from the rule's creation.
        $this->clock->advance(5);
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(1);

        $this->clock->advance(5);
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(2);

        expect($this->rules->find('192.0.2.1'))
            ->attempts->toBe(2)
            ->lastAttemptAt->toEqual($at(10));
    });

    it('keeps the count after a pause and resets it after a long one', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(), $at(86400)));
        $this->rules->recordAttempt('192.0.2.1', 5, 1800);
        $this->rules->recordAttempt('192.0.2.1', 5, 1800);

        $this->clock->advance(6);
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(2);

        $this->clock->advance(1800);
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(2);

        $this->clock->advance(1801);
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(0)
            ->and($this->rules->find('192.0.2.1')?->lastAttemptAt)->toEqual($at(3607));
    });

    it('records no attempt without a rule', function () {
        expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(0)
            ->and($this->rules->find('192.0.2.1'))->toBeNull();
    });

    it('escalates an active temporary ban to a permanent one', function () use ($at) {
        $this->rules->save($ban = new Rule('192.0.2.1', RuleType::TemporaryDeny, Reason::MinutelyLimit, $at(-10), $at(3600), 9, $at(-1)));

        expect($this->rules->escalate('192.0.2.1'))->toBeTrue()
            ->and($this->rules->find('192.0.2.1'))->toEqual($ban->escalated($at()))
            ->and($this->rules->escalate('192.0.2.1'))->toBeFalse();

        $this->clock->advance(10 * 365 * 86400);
        expect($this->rules->find('192.0.2.1')?->type)->toBe(RuleType::Deny);
    });

    it('escalates nothing but an active temporary ban', function () use ($at) {
        $this->rules->save($allow = Rule::allow('192.0.2.1', $at(-10)));
        $this->rules->save($deny = Rule::deny('192.0.2.2', Reason::ManualBan, $at(-10), $at(60)));
        $this->rules->save($expired = Rule::temporaryDeny('192.0.2.3', Reason::MinutelyLimit, $at(-10), $at()));

        expect($this->rules->escalate('192.0.2.1'))->toBeFalse()
            ->and($this->rules->escalate('192.0.2.2'))->toBeFalse()
            ->and($this->rules->escalate('192.0.2.3'))->toBeFalse()
            ->and($this->rules->escalate('192.0.2.4'))->toBeFalse()
            ->and($this->rules->find('192.0.2.1'))->toEqual($allow)
            ->and($this->rules->find('192.0.2.2'))->toEqual($deny)
            ->and($this->rules->find('192.0.2.4'))->toBeNull();

        $this->clock->advance(-1);
        expect($this->rules->find('192.0.2.3'))->toEqual($expired);
    });

    it('lifts an active temporary ban and nothing else', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(-10), $at(3600)));
        $this->rules->save($allow = Rule::allow('192.0.2.2', $at(-10)));
        $this->rules->save($deny = Rule::deny('192.0.2.3', Reason::ManualBan, $at(-10), $at(60)));
        $this->rules->save($expired = Rule::temporaryDeny('192.0.2.4', Reason::MinutelyLimit, $at(-10), $at()));

        expect($this->rules->lift('192.0.2.1'))->toBeTrue()
            ->and($this->rules->find('192.0.2.1'))->toBeNull()
            ->and($this->rules->lift('192.0.2.1'))->toBeFalse()
            ->and($this->rules->lift('192.0.2.2'))->toBeFalse()
            ->and($this->rules->lift('192.0.2.3'))->toBeFalse()
            ->and($this->rules->lift('192.0.2.4'))->toBeFalse()
            ->and($this->rules->lift('192.0.2.5'))->toBeFalse()
            ->and($this->rules->find('192.0.2.2'))->toEqual($allow)
            ->and($this->rules->find('192.0.2.3'))->toEqual($deny);

        $this->clock->advance(-1);
        expect($this->rules->find('192.0.2.4'))->toEqual($expired);
    });

    it('lists active rules newest first, then by address', function () use ($at) {
        $this->rules->save($b = Rule::deny('192.0.2.2', Reason::ManualBan, $at(-10)));
        $this->rules->save($a = Rule::deny('192.0.2.1', Reason::ManualBan, $at(-10)));
        $this->rules->save($newest = Rule::allow('2001:db8::1', $at(-5)));
        $this->rules->save($temporary = Rule::temporaryDeny('192.0.2.3', Reason::HourlyLimit, $at(-20), $at(60)));
        $this->rules->save(Rule::temporaryDeny('192.0.2.4', Reason::HourlyLimit, $at(-20), $at(-1)));

        expect($this->rules->list())->toEqual([$newest, $a, $b, $temporary])
            ->and($this->rules->list(limit: 2, offset: 1))->toEqual([$a, $b])
            ->and($this->rules->list(RuleType::Deny))->toEqual([$a, $b])
            ->and($this->rules->list(RuleType::TemporaryDeny))->toEqual([$temporary])
            ->and($this->rules->count())->toBe(4)
            ->and($this->rules->count(RuleType::Allow))->toBe(1);
    });

    it('gives the bans the edge gets, manual or for good, newest first, paged by key', function () use ($at) {
        $this->rules->save($manual = Rule::deny('192.0.2.1', Reason::ManualBan, $at(-10), $at(60)));
        $this->rules->save($manualB = Rule::deny('192.0.2.2', Reason::ManualBan, $at(-10)));
        $this->rules->save($older = Rule::deny('192.0.2.3', Reason::ManualBan, $at(-30)));
        $this->rules->save($forGood = Rule::deny('198.51.100.1', Reason::Honeypot, $at(-5)));
        $this->rules->save(Rule::deny('198.51.100.2', Reason::Honeypot, $at(-1), $at(86400)));
        $this->rules->save(Rule::deny('198.51.100.3', Reason::ManualBan, $at(-50), $at(-1)));
        $this->rules->save(Rule::temporaryDeny('198.51.100.4', Reason::HourlyLimit, $at(-1), $at(60)));
        $this->rules->save(Rule::allow('198.51.100.5', $at(-1)));

        expect($this->rules->edgeBans(true, 10))->toEqual([$manual, $manualB, $older])
            ->and($this->rules->edgeBans(true, 1, $manual))->toEqual([$manualB])
            ->and($this->rules->edgeBans(true, 10, $manualB))->toEqual([$older])
            ->and($this->rules->edgeBans(true, 10, $older))->toBe([])
            ->and($this->rules->edgeBans(false, 10))->toEqual([$forGood])
            ->and($this->rules->countEdgeBans())->toBe(4);

        // A newer ban saved, or the page's last deleted, between pages changes nothing after it.
        $this->rules->save(Rule::deny('192.0.2.9', Reason::ManualBan, $at()));
        $this->rules->delete('192.0.2.1');

        expect($this->rules->edgeBans(true, 10, $manual))->toEqual([$manualB, $older]);
    });

    it('gives as edge bans exactly the rules DesiredBlocklist::pushes() says go to the edge', function () use ($at) {
        foreach (Reason::cases() as $i => $reason) {
            foreach ([null, 60, -1] as $j => $expiresIn) {
                $expiry = $expiresIn === null ? null : $at($expiresIn);
                $this->rules->save(Rule::deny("192.0.{$j}.{$i}", $reason, $at(-10 - $i), $expiry));
                $this->rules->save(Rule::temporaryDeny("198.51.{$j}.{$i}", $reason, $at(-10 - $i), $expiry ?? $at(60)));
            }

            $this->rules->save(Rule::deny("203.0.113.{$i}", $reason, $at(-$i), $i % 2 === 0 ? null : $at(600)));
        }

        $this->rules->save(Rule::allow('2001:db8::1', $at(-1)));
        $ips = static fn (array $rules): array => array_values(array_unique(array_map(static fn (Rule $rule): string => $rule->ip, $rules)));
        $pushed = $ips(array_filter($this->rules->list(limit: 1000), DesiredBlocklist::pushes(...)));
        $edge = $ips([...$this->rules->edgeBans(true, 1000), ...$this->rules->edgeBans(false, 1000)]);
        sort($pushed);
        sort($edge);

        expect($edge)->toBe($pushed)
            ->and($this->rules->countEdgeBans())->toBe(count($pushed));
    });

    it('rejects a page out of bounds', function (int $limit, int $offset) {
        $this->rules->list(limit: $limit, offset: $offset);
    })->throws(InvalidArgumentException::class)->with([[0, 0], [1001, 0], [10, -1]]);

    it('prunes rules expired at or before a time', function () use ($at) {
        $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $at(-100), $at(-1)));
        $this->rules->save(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $at(-100), $at()));
        $this->rules->save($active = Rule::temporaryDeny('192.0.2.3', Reason::MinutelyLimit, $at(-100), $at(1)));
        $this->rules->save($permanent = Rule::deny('192.0.2.4', Reason::ManualBan, $at(-100)));

        expect($this->rules->prune($at()))->toBe(2)
            ->and($this->rules->prune($at()))->toBe(0)
            ->and($this->rules->list())->toEqual([$active, $permanent]);
    });
}
