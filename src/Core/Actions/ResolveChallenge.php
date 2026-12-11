<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\ChallengeOutcome;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\CaptchaPassed;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Visitor;

/**
 * A challenged visitor answers the CAPTCHA (2.x: captchaResponse() and
 * unban()).
 *
 * When the CAPTCHA is solved, the visitor's temporary ban is lifted and
 * every Resettable stage forgets what it counted for them, so the next
 * request goes through instead of tripping the same filter window again.
 * A permanent ban is never lifted: such a visitor gets Denied without the
 * CAPTCHA being checked, which also spares the provider a request.
 *
 * Cost: one rule lookup, the CAPTCHA check, and on success one
 * conditional delete and one counter delete per reset window.
 */
final readonly class ResolveChallenge
{
    public function __construct(
        private RuleRepository $rules,
        private InspectionPipeline $pipeline,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  The parsed request body of the challenge form.
     */
    public function __invoke(Visitor $visitor, CaptchaInterface $captcha, array $input): ChallengeOutcome
    {
        if ($this->rules->find($visitor->ip)?->type === RuleType::Deny) {
            return ChallengeOutcome::Denied;
        }

        if (! $captcha->verify($visitor, $input)) {
            return ChallengeOutcome::Failed;
        }

        // lift() only deletes a temporary ban that is still stored: a ban
        // escalated since find() stays, and the next request is denied.
        $lifted = $this->rules->lift($visitor->ip);
        $this->pipeline->reset($visitor);
        $this->events?->dispatch(new CaptchaPassed($visitor, $lifted));

        return ChallengeOutcome::Passed;
    }
}
