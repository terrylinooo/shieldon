<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;
use Shieldon\Core\Actions\BanIp;

/**
 * The ban a deny verdict asks for (Verdict::deny(ban: ...)): the Firewall
 * stores it through RequestedBans, so the stage that asks stays free of
 * side effects and the panel's dry run may run it. A stage that asks for
 * bans says so in its description (StageDescription::$bans), so the
 * order check can warn about the stages that can allow below it.
 *
 * A ban may wait for more than one such request (waitingFor()): with
 * $after above 1, RequestedBans counts the requests that asked for it, by
 * client and reason, and stores the ban once $after of them came within
 * $within seconds or so (see RequestedBans). Each of them is denied all
 * the same.
 */
final readonly class BanRequest
{
    /** The most requests a ban may wait for. */
    public const MAX_AFTER = 100;

    /** The longest window those requests may be counted in: a day. */
    public const MAX_WITHIN = 86400;

    /**
     * The window the requests are counted in; null when $after is 1.
     */
    public ?int $within;

    /**
     * @param  int|null  $seconds  How long the ban lasts; null for good.
     * @param  int  $after  How many requests asking for it, within $within seconds, the ban waits for; 1 bans at the first.
     * @param  int|null  $within  The window those requests are counted in, in seconds; needed when $after is above 1.
     *
     * @throws InvalidArgumentException when $seconds is not between 1 and BanIp::MAX_SECONDS, or $after or $within is out of range.
     */
    public function __construct(public ?int $seconds, public int $after = 1, ?int $within = null)
    {
        if ($seconds !== null && ($seconds < 1 || $seconds > BanIp::MAX_SECONDS)) {
            throw new InvalidArgumentException(sprintf(
                'A ban must last between 1 and %d seconds (null for good), %d given.', BanIp::MAX_SECONDS, $seconds,
            ));
        }

        if ($after < 1 || $after > self::MAX_AFTER) {
            throw new InvalidArgumentException(sprintf('A ban may wait for between 1 and %d requests, %d given.', self::MAX_AFTER, $after));
        }

        if ($after > 1 && ($within === null || $within < 1 || $within > self::MAX_WITHIN)) {
            throw new InvalidArgumentException(sprintf(
                'A ban that waits for %d requests needs a window of between 1 and %d seconds, %s given.', $after, self::MAX_WITHIN, $within ?? 'none',
            ));
        }

        $this->within = $after > 1 ? $within : null;
    }

    public static function forGood(): self
    {
        return new self(null);
    }

    /**
     * @throws InvalidArgumentException when $seconds is out of range.
     */
    public static function for(int $seconds): self
    {
        return new self($seconds);
    }

    /**
     * This ban, stored only at the $after-th request asking for it within
     * $within seconds.
     *
     * @throws InvalidArgumentException when $after or $within is out of range.
     */
    public function waitingFor(int $after, int $within): self
    {
        return new self($this->seconds, $after, $within);
    }
}
