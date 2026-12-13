<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

/**
 * What a catalogue says of a path (ProbeCatalogue::find()): the group and
 * the pattern it matched, and the exception that lets it through, if any.
 */
final readonly class ProbeMatch
{
    /**
     * @param  string  $path  The path as compared: decoded, resolved, in lower case.
     * @param  string  $group  The group of the pattern, ProbeCatalogue::CUSTOM for an administrator's own.
     * @param  string  $pattern  The pattern, in lower case.
     * @param  string|null  $exception  The exception that matches the path too, which wins; null when none does.
     */
    public function __construct(
        public string $path,
        public string $group,
        public string $pattern,
        public ?string $exception = null,
    ) {}

    /**
     * Whether the path counts as a probe: no exception covers it.
     */
    public function isProbe(): bool
    {
        return $this->exception === null;
    }
}
