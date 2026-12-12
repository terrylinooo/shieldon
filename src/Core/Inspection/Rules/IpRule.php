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
use Shieldon\Core\Net\IpSet;

/**
 * Allow and deny lists of IP addresses and CIDR ranges, IPv4 and IPv6.
 *
 * The allow list wins: an allowed visitor skips every later stage. With
 * $denyAll, every visitor not on the allow list is denied (2.x strict mode).
 */
final readonly class IpRule implements DescribedStage
{
    private IpSet $allow;

    private IpSet $deny;

    /**
     * @param  iterable<string>  $allow
     * @param  iterable<string>  $deny
     *
     * @throws InvalidArgumentException when an entry is not a valid address or range.
     */
    public function __construct(iterable $allow = [], iterable $deny = [], private bool $denyAll = false)
    {
        $this->allow = IpSet::from($allow);
        $this->deny = IpSet::from($deny);
    }

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'ip',
            name: 'IP addresses',
            description: 'Allows the addresses and ranges on its allow list, which then skip every later stage, and denies those on its deny list, or every address not allowed when that is on. Checked in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Allow, Action::Deny],
            cost: StageCost::Memory,
            settings: ['rules.ip.'],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $match = $this->allow->match($visitor->ip);

        if ($match !== null) {
            return Verdict::allow(Reason::IpAllowed, $match);
        }

        $match = $this->deny->match($visitor->ip);

        if ($match !== null) {
            return Verdict::deny(Reason::IpDenied, $match);
        }

        if ($this->denyAll) {
            return Verdict::deny(Reason::IpDenied, 'not on the allow list');
        }

        return null;
    }
}
