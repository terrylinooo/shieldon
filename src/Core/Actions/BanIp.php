<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Rules\Rule;

/**
 * An administrator bans an IP address (2.x: the panel's "ban" button).
 *
 * The visitor is refused, not challenged: a CAPTCHA cannot lift a manual
 * ban. Without $seconds the ban is permanent. The ban replaces any rule
 * the address had, an allow included.
 */
final readonly class BanIp
{
    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @param  int|null  $seconds  How long the ban lasts; null for good.
     *
     * @throws InvalidArgumentException when the IP is not valid or $seconds is below one.
     */
    public function __invoke(string $ip, ?int $seconds = null): Rule
    {
        if ($seconds !== null && $seconds < 1) {
            throw new InvalidArgumentException(sprintf('A ban must last at least one second, %d given.', $seconds));
        }

        $now = $this->clock->now();
        $rule = Rule::deny($ip, Reason::ManualBan, $now, $seconds === null ? null : $now->setTimestamp($now->getTimestamp() + $seconds));

        $this->rules->save($rule);
        $this->events?->dispatch(new IpBanned($rule, manual: true));

        return $rule;
    }
}
