<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;

/**
 * An administrator lifts the ban of an IP address, permanent or temporary,
 * manual or automatic.
 *
 * An allow rule is not a ban and is left alone. The filters may still
 * challenge the address for what they counted; ResetCounters starts those
 * counts over.
 */
final readonly class UnbanIp
{
    public function __construct(
        private RuleRepository $rules,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * Returns the ban that was lifted, or null when the address had none.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function __invoke(string $ip): ?Rule
    {
        $ip = IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));

        $rule = $this->rules->find($ip);

        if ($rule === null || $rule->type === RuleType::Allow || ! $this->rules->delete($ip, RuleType::Deny, RuleType::TemporaryDeny)) {
            return null;
        }

        $this->events?->dispatch(new IpUnbanned($rule));

        return $rule;
    }
}
