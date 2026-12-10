<?php

declare(strict_types=1);

namespace Shieldon\Core\Clock;

use DateTimeImmutable;

/**
 * Whole-second UTC times, the precision every store keeps.
 *
 * Stores save times as Unix timestamps, so records are built with these
 * helpers: a record read back from any store equals the one saved.
 */
final class Timestamp
{
    public static function at(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$timestamp);
    }

    public static function truncate(DateTimeImmutable $time): DateTimeImmutable
    {
        return self::at($time->getTimestamp());
    }

    public static function nullable(?int $timestamp): ?DateTimeImmutable
    {
        return $timestamp === null ? null : self::at($timestamp);
    }
}
