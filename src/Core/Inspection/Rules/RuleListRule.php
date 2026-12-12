<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Escalation;
use Shieldon\Core\Rules\Rule;

/**
 * Applies the rules stored in a RuleRepository (2.x rule table): manual
 * allows and bans, and the temporary bans of challenged visitors.
 *
 * An allowed IP skips every later stage. A banned IP is denied. A
 * temporarily banned IP is challenged; with an Escalation, each request it
 * sends while banned counts as an attempt, and enough attempts in quick
 * succession turn the ban permanent (2.x "failed attempts in a row").
 * Without one, the default as in 2.x, a temporary ban never escalates.
 *
 * Cost: one primary key lookup per request, plus one write per request
 * from a temporarily banned visitor when escalation is on. Context:
 * `retry_after` (seconds) for bans that expire, and STORED_RULE on every
 * deny and challenge, so TemporaryBans knows the visitor already has a
 * rule without looking it up again.
 */
final readonly class RuleListRule implements DescribedStage
{
    /**
     * The context key holding the RuleType value of the stored rule that
     * gave the verdict. Internal: not meant to be shown to visitors.
     *
     * Only this stage sets it. TemporaryBans skips any verdict carrying it,
     * on the promise that the visitor already has a rule, so a stage that
     * sets it without one would let its visitors go unbanned.
     */
    public const STORED_RULE = 'stored_rule';

    /**
     * The context key holding the attempt count on the verdict of a request
     * that turned a temporary ban permanent, so the Firewall can announce
     * the escalation. Internal, like STORED_RULE.
     */
    public const ESCALATED = 'escalated_after';

    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private ?Escalation $escalation = null,
    ) {}

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'rule_list',
            name: 'Stored rules',
            description: 'Applies the allows and bans stored in the database: those made on the Rules page, with the API or shieldon:ban, and the temporary bans of challenged visitors. An allowed address skips every later stage, a banned one is denied, and a temporarily banned one is challenged until the ban ends or it passes the CAPTCHA. One database lookup per request.',
            kind: StageKind::Rule,
            verdicts: [Action::Allow, Action::Deny, Action::Challenge],
            cost: StageCost::Database,
            settings: ['bans.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $rule = $this->rules->find($visitor->ip);

        return match ($rule?->type) {
            null => null,
            RuleType::Allow => Verdict::allow(Reason::IpAllowed, 'rule list'),
            RuleType::Deny => Verdict::deny($rule->reason, 'rule list', $this->context($rule)),
            RuleType::TemporaryDeny => $this->temporaryDeny($rule),
        };
    }

    private function temporaryDeny(Rule $rule): Verdict
    {
        if ($this->escalation !== null) {
            $attempts = $this->rules->recordAttempt($rule->ip, $this->escalation->within, $this->escalation->resetAfter);

            // escalate() only turns a temporary ban that is still stored
            // into a permanent one: a rule lifted or replaced since find()
            // stays as it is, and this request is only challenged.
            if ($attempts >= $this->escalation->attempts && $this->rules->escalate($rule->ip)) {
                return Verdict::deny(
                    $rule->reason,
                    sprintf('rule list, escalated after %d attempts', $attempts),
                    [self::STORED_RULE => RuleType::Deny->value, self::ESCALATED => $attempts],
                );
            }
        }

        return Verdict::challenge($rule->reason, 'rule list', $this->context($rule));
    }

    /**
     * @return array<string, int|string>
     */
    private function context(Rule $rule): array
    {
        $seconds = $rule->secondsLeft($this->clock->now());

        return ($seconds === null ? [] : ['retry_after' => $seconds]) + [self::STORED_RULE => $rule->type->value];
    }
}
