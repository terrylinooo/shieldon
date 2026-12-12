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
 */
final readonly class BanRequest
{
    /**
     * @param  int|null  $seconds  How long the ban lasts; null for good.
     *
     * @throws InvalidArgumentException when $seconds is not between 1 and BanIp::MAX_SECONDS.
     */
    public function __construct(public ?int $seconds)
    {
        if ($seconds !== null && ($seconds < 1 || $seconds > BanIp::MAX_SECONDS)) {
            throw new InvalidArgumentException(sprintf(
                'A ban must last between 1 and %d seconds (null for good), %d given.', BanIp::MAX_SECONDS, $seconds,
            ));
        }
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
}
