<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Bans challenged visitors for a while, as 2.x did when a filter tripped.
 *
 * Without it a challenge lasts only as long as the filter window that
 * tripped (a second, a minute). With it the visitor stays challenged until
 * the ban expires or they pass the challenge, and RuleListRule can escalate
 * the ban when they keep hammering.
 *
 * A visitor that already has an active rule keeps it: a temporarily banned
 * visitor is challenged by RuleListRule itself, and its ban must not be
 * extended or its attempt count reset by being saved again.
 *
 * The lookup and the save are two statements, not one atomic insert. Two
 * challenged requests from the same visitor at the same moment may both
 * save a ban, the later one restarting it; and a rule stored for the
 * visitor in between (an admin's allow, say) can be replaced by the ban.
 * Both need a challenge and a rule change within the same instant, and
 * cost at most one ban too many or a rule to store again.
 */
final readonly class TemporaryBans
{
    /**
     * @throws InvalidArgumentException when $seconds is below one.
     */
    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private int $seconds = 3600,
    ) {
        if ($seconds < 1) {
            throw new InvalidArgumentException(sprintf('A temporary ban must last at least one second, %d given.', $seconds));
        }
    }

    /**
     * Ban the visitor when the verdict challenges them, and return the
     * verdict the visitor should get; see ban() and announce().
     */
    public function record(Visitor $visitor, Verdict $verdict): Verdict
    {
        $ban = $this->ban($visitor, $verdict);

        return $ban === null ? $verdict : $this->announce($verdict, $ban);
    }

    /**
     * Ban the visitor when the verdict challenges them, and return the new
     * ban, or null when none was stored. A challenge from a stored rule
     * (RuleListRule) costs nothing; any other costs one lookup, and one
     * write for a visitor not banned yet.
     */
    public function ban(Visitor $visitor, Verdict $verdict): ?Rule
    {
        if ($verdict->action !== Action::Challenge || $verdict->reason === null) {
            return null;
        }

        if (isset($verdict->context[RuleListRule::STORED_RULE]) || $this->rules->find($visitor->ip) !== null) {
            return null;
        }

        $now = $this->clock->now();
        $ban = Rule::temporaryDeny($visitor->ip, $verdict->reason, $now, $now->modify(sprintf('+%d seconds', $this->seconds)));
        $this->rules->save($ban);

        return $ban;
    }

    /**
     * The verdict for a visitor just banned. The ban outlasts the filter
     * window that tripped, so `retry_after` becomes the ban's length (or
     * stays the window's, when that is longer): the visitor and a client
     * honouring Retry-After learn when the challenge really ends.
     */
    public function announce(Verdict $verdict, Rule $ban): Verdict
    {
        $window = $verdict->context['retry_after'] ?? 0;

        return $verdict->withContext([
            'retry_after' => max(is_int($window) ? $window : 0, $ban->secondsLeft($this->clock->now()) ?? $this->seconds),
        ]);
    }
}
