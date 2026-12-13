<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

use InvalidArgumentException;
use Throwable;

/**
 * A probe pattern, or a catalogue of them, that cannot be used. The
 * message quotes the pattern and says what is wrong with it;
 * $inExceptions says whether it is one of a catalogue's exceptions (or
 * their count) rather than of its groups.
 */
final class InvalidProbePattern extends InvalidArgumentException
{
    public function __construct(string $message, public readonly bool $inExceptions = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * This error, as one of a catalogue's exceptions.
     */
    public function inExceptions(): self
    {
        return $this->inExceptions ? $this : new self($this->getMessage(), true, $this);
    }
}
