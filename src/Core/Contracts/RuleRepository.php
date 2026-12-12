<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use DateTimeImmutable;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;

/**
 * Stored allow and deny decisions, one per IP address (2.x rule table).
 *
 * IP addresses are passed in canonical form (IpAddress::canonical(), as
 * Visitor::$ip and Rule::$ip hold them). A rule whose expiry has passed is
 * treated as missing by every method except prune(), which deletes it.
 * Implementations read the current time from their Clock.
 */
interface RuleRepository
{
    /**
     * The active rule for an IP address, or null when there is none.
     */
    public function find(string $ip): ?Rule;

    /**
     * Store a rule, replacing any rule for the same IP address.
     */
    public function save(Rule $rule): void;

    /**
     * Delete the rule for an IP address, active or expired. Returns whether
     * there was one.
     *
     * Given $types, the rule is deleted only when it is of one of them, in
     * the same write: an action that read a ban never deletes an allow
     * saved since, and the other way round.
     */
    public function delete(string $ip, RuleType ...$types): bool;

    /**
     * Count one more request from a visitor covered by an active rule and
     * return the new attempt count, atomically.
     *
     * The count goes up by one when the previous attempt (or, before the
     * first, the rule's creation) was at most $within seconds ago, drops to
     * zero when it was more than $resetAfter seconds ago, and stays the same
     * in between. Either way the attempt time becomes now. Returns zero and
     * changes nothing when there is no active rule.
     */
    public function recordAttempt(string $ip, int $within, int $resetAfter): int;

    /**
     * Turn the active temporary ban of an IP address into a permanent one,
     * Rule::escalated() at the current time, in one conditional write.
     * Returns false and changes nothing when the address has no active
     * temporary ban, for instance because it was lifted or replaced since
     * it was read: a rule saved meanwhile is never overwritten.
     */
    public function escalate(string $ip): bool;

    /**
     * Delete the active temporary ban of an IP address, as passing a
     * challenge does, in one conditional write. Returns false and changes
     * nothing when the address has no active temporary ban: a permanent
     * ban or an allow saved since the ban was read is never deleted.
     */
    public function lift(string $ip): bool;

    /**
     * Active rules, newest first, optionally of one type.
     *
     * @return list<Rule>
     */
    public function list(?RuleType $type = null, int $limit = 50, int $offset = 0): array;

    /**
     * The number of active rules, optionally of one type.
     */
    public function count(?RuleType $type = null): int;

    /**
     * Active bans the edge firewalls get, newest first (as list()): with
     * $manual, the Deny rules with Reason::ManualBan, whatever their
     * expiry; without, the other Deny rules that never expire. A ban a
     * stage asked for with an expiry is in neither, so reading these
     * scales with what is pushed, not with every automatic ban. Pages go
     * by key: $after is the last rule of the previous page, so rules
     * saved or deleted meanwhile neither repeat nor skip one.
     *
     * @return list<Rule>
     */
    public function edgeBans(bool $manual, int $limit, ?Rule $after = null): array;

    /**
     * The number of rules edgeBans() gives, both kinds.
     */
    public function countEdgeBans(): int;

    /**
     * Delete every rule that expired at or before $cutoff, usually the
     * current time. Returns how many were deleted. Meant for a scheduled
     * clean-up, not the request path.
     */
    public function prune(DateTimeImmutable $cutoff): int;
}
