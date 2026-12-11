<?php

declare(strict_types=1);

namespace Shieldon\Core\Rules;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Net\IpAddress;

/**
 * A stored decision about one IP address: a manual allow or ban, or an
 * automatic temporary ban, with an optional expiry.
 *
 * Times are kept to the second, as every store keeps them. `attempts`
 * counts the requests a banned visitor kept sending in quick succession;
 * see RuleRepository::recordAttempt().
 */
final readonly class Rule
{
    /**
     * The IP address in canonical form (IpAddress::canonical()).
     */
    public string $ip;

    public DateTimeImmutable $createdAt;

    /**
     * When the rule stops applying, or null when it never does.
     */
    public ?DateTimeImmutable $expiresAt;

    /**
     * When the last attempt was counted, or null before the first one.
     */
    public ?DateTimeImmutable $lastAttemptAt;

    /**
     * @throws InvalidArgumentException when the IP is not valid, the expiry
     *                                  is not after the creation time or attempts is negative.
     */
    public function __construct(
        string $ip,
        public RuleType $type,
        public Reason $reason,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $expiresAt = null,
        public int $attempts = 0,
        ?DateTimeImmutable $lastAttemptAt = null,
    ) {
        $this->ip = IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));

        $this->createdAt = Timestamp::truncate($createdAt);
        $this->expiresAt = $expiresAt === null ? null : Timestamp::truncate($expiresAt);
        $this->lastAttemptAt = $lastAttemptAt === null ? null : Timestamp::truncate($lastAttemptAt);

        if ($this->expiresAt !== null && $this->expiresAt <= $this->createdAt) {
            throw new InvalidArgumentException('A rule must expire after it is created.');
        }

        if ($attempts < 0) {
            throw new InvalidArgumentException(sprintf('Attempts cannot be negative, %d given.', $attempts));
        }
    }

    public static function allow(string $ip, DateTimeImmutable $now, ?DateTimeImmutable $expiresAt = null): self
    {
        return new self($ip, RuleType::Allow, Reason::IpAllowed, $now, $expiresAt);
    }

    public static function deny(string $ip, Reason $reason, DateTimeImmutable $now, ?DateTimeImmutable $expiresAt = null): self
    {
        return new self($ip, RuleType::Deny, $reason, $now, $expiresAt);
    }

    public static function temporaryDeny(string $ip, Reason $reason, DateTimeImmutable $now, DateTimeImmutable $expiresAt): self
    {
        return new self($ip, RuleType::TemporaryDeny, $reason, $now, $expiresAt);
    }

    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return $this->expiresAt === null || $this->expiresAt->getTimestamp() > $now->getTimestamp();
    }

    /**
     * Seconds until the rule expires, at least one, or null when it never does.
     */
    public function secondsLeft(DateTimeImmutable $now): ?int
    {
        return $this->expiresAt === null
            ? null
            : max(1, $this->expiresAt->getTimestamp() - $now->getTimestamp());
    }

    /**
     * This rule after one more attempt at $now; see RuleRepository::recordAttempt().
     */
    public function afterAttempt(DateTimeImmutable $now, int $within, int $resetAfter): self
    {
        $gap = $now->getTimestamp() - ($this->lastAttemptAt ?? $this->createdAt)->getTimestamp();

        $attempts = match (true) {
            $gap <= $within => $this->attempts + 1,
            $gap > $resetAfter => 0,
            default => $this->attempts,
        };

        return new self($this->ip, $this->type, $this->reason, $this->createdAt, $this->expiresAt, $attempts, $now);
    }

    /**
     * This rule turned into a permanent ban for the same reason, with its
     * attempt count reset, as 2.x did when a temporary ban escalated. The
     * attempt at $now that triggered the escalation is its last attempt.
     */
    public function escalated(DateTimeImmutable $now): self
    {
        return new self($this->ip, RuleType::Deny, $this->reason, $now, null, 0, $now);
    }
}
