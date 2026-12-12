<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Denies user agents that contain a listed fragment (case-insensitive).
 *
 * Fragments are plain text, not regular expressions, so a list entry can
 * never break or slow down matching. With $denyEmpty, a missing or blank
 * User-Agent is denied too (2.x strict mode).
 */
final readonly class UserAgentRule implements DescribedStage
{
    /**
     * @var list<string>
     */
    private array $deny;

    /**
     * @param  iterable<string>  $deny
     *
     * @throws InvalidArgumentException when a fragment is blank.
     */
    public function __construct(iterable $deny = [], private bool $denyEmpty = false)
    {
        $this->deny = Fragments::from($deny, 'user agent');
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'user_agent',
            name: 'User agents',
            description: 'Denies requests whose User-Agent contains a listed fragment (case-insensitive), and an empty one when that is on. Checked in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['rules.user_agent.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $userAgent = trim($visitor->userAgent);

        if ($userAgent === '') {
            return $this->denyEmpty ? Verdict::deny(Reason::UserAgentDenied, 'empty user agent') : null;
        }

        $match = Fragments::find($userAgent, $this->deny);

        return $match === null ? null : Verdict::deny(Reason::UserAgentDenied, $match);
    }
}
