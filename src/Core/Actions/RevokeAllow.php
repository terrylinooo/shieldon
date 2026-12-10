<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Events\AllowRevoked;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;

/**
 * An administrator takes back the allow of an IP address, so the address
 * goes through every stage again. The counterpart of UnbanIp: a ban is not
 * an allow and is left alone.
 */
final readonly class RevokeAllow
{
    public function __construct(
        private RuleRepository $rules,
        private ?EventDispatcherInterface $events = null,
    ) {}

    /**
     * Returns the allow that was deleted, or null when the address had none.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function __invoke(string $ip): ?Rule
    {
        $ip = IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));

        $rule = $this->rules->find($ip);

        if ($rule === null || $rule->type !== RuleType::Allow || ! $this->rules->delete($ip, RuleType::Allow)) {
            return null;
        }

        $this->events?->dispatch(new AllowRevoked($rule));

        return $rule;
    }
}
