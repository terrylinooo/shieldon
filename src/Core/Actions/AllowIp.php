<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\IpAllowed;
use Shieldon\Core\Rules\Rule;

/**
 * An administrator allows an IP address (2.x: the panel's "allow" button).
 *
 * The visitor skips every stage after RuleListRule, the filters included.
 * Without $seconds the allow is permanent. It replaces any rule the address
 * had, a ban included.
 */
final readonly class AllowIp
{
    /**
     * A hundred years: longer is a permanent allow, so leave $seconds out.
     */
    public const MAX_SECONDS = BanIp::MAX_SECONDS;

    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * @param  int|null  $seconds  How long the allow lasts; null for good.
     *
     * @throws InvalidArgumentException when the IP is not valid or $seconds is not between one and MAX_SECONDS.
     */
    public function __invoke(string $ip, ?int $seconds = null): Rule
    {
        if ($seconds !== null && ($seconds < 1 || $seconds > self::MAX_SECONDS)) {
            throw new InvalidArgumentException(sprintf(
                'An allow must last between 1 and %d seconds (leave the duration out for a permanent allow), %d given.', self::MAX_SECONDS, $seconds,
            ));
        }

        $now = $this->clock->now();
        $rule = Rule::allow($ip, $now, $seconds === null ? null : $now->setTimestamp($now->getTimestamp() + $seconds));

        $this->rules->save($rule);
        $this->events?->dispatch(new IpAllowed($rule));

        return $rule;
    }
}
