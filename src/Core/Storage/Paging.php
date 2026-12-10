<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage;

use InvalidArgumentException;

/**
 * Bounds for the limit and offset of list methods.
 *
 * Public API for store implementations (Shieldon's own and third-party
 * ones), covered by semantic versioning.
 */
final class Paging
{
    public const MAX_LIMIT = 1000;

    /**
     * @throws InvalidArgumentException when the limit is not between 1 and
     *                                  MAX_LIMIT or the offset is negative.
     */
    public static function assert(int $limit, int $offset): void
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException(sprintf('The limit must be between 1 and %d, %d given.', self::MAX_LIMIT, $limit));
        }

        if ($offset < 0) {
            throw new InvalidArgumentException(sprintf('The offset cannot be negative, %d given.', $offset));
        }
    }
}
